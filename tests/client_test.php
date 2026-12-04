<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace paygw_waafipay;

use paygw_waafipay\api\api_exception;
use paygw_waafipay\api\client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_transport.php');

/**
 * Unit tests for the WaafiPay API client.
 *
 * @package    paygw_waafipay
 * @category   test
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_waafipay\api\client
 */
final class client_test extends \basic_testcase {
    /** @var array Sample configuration. */
    private const CONFIG = [
        'environment' => 'sandbox',
        'merchantuid' => 'M1234567',
        'apiuserid' => '7654321',
        'apikey' => 'API-TEST-KEY-0000000000',
        'storeid' => '1234567',
        'hppkey' => 'HPP-TEST-KEY-0000000000',
    ];

    public function test_hpp_purchase_builds_documented_request(): void {
        $fake = (new fake_transport())->queue(['hppUrl' => 'https://sandbox.waafipay.com/hpp/x', 'orderId' => '77']);
        $params = (new client(self::CONFIG, $fake))->hpp_purchase('MDLabc', 10.5, 'USD', '252611111111',
            '<b>Course fee</b>', 'https://moodle.test/ok', 'https://moodle.test/fail');

        $this->assertSame('https://sandbox.waafipay.com/hpp/x', $params['hppUrl']);
        $this->assertSame(client::SANDBOX_URL, $fake->urls[0]);

        $body = $fake->requests[0];
        $this->assertSame('1.0', $body['schemaVersion']);
        $this->assertSame('WEB', $body['channelName']);
        $this->assertSame('HPP_PURCHASE', $body['serviceName']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $body['requestId']);

        $sp = $body['serviceParams'];
        $this->assertSame(1234567, $sp['storeId']);
        $this->assertSame('HPP-TEST-KEY-0000000000', $sp['hppKey']);
        $this->assertArrayNotHasKey('apiKey', $sp);
        $this->assertSame('252611111111', $sp['payerInfo']['subscriptionId']);
        $this->assertSame(2, $sp['hppRespDataFormat']);
        $this->assertSame('10.50', $sp['transactionInfo']['amount']);
        $this->assertSame('Course fee', $sp['transactionInfo']['description']);
    }

    public function test_api_purchase_uses_api_credentials(): void {
        $fake = (new fake_transport())->queue(['state' => 'APPROVED', 'transactionId' => '9001', 'txAmount' => '5.00']);
        $params = (new client(self::CONFIG + [], $fake))->api_purchase('MDLabc', 5, 'USD', '252611111111', 'Fee');

        $this->assertSame('APPROVED', $params['state']);
        $sp = $fake->requests[0]['serviceParams'];
        $this->assertSame('API_PURCHASE', $fake->requests[0]['serviceName']);
        $this->assertSame('7654321', $sp['apiUserId']);
        $this->assertSame('API-TEST-KEY-0000000000', $sp['apiKey']);
        $this->assertSame('252611111111', $sp['payerInfo']['accountNo']);
        $this->assertSame('MDLabc', $sp['transactionInfo']['invoiceId']);
    }

    public function test_live_environment_uses_live_url(): void {
        $client = new client(['environment' => 'live'] + self::CONFIG, new fake_transport());
        $this->assertSame(client::LIVE_URL, $client->get_endpoint());
    }

    public function test_error_response_throws(): void {
        $fake = (new fake_transport())->queue([], '5309', 'RCS_HPP_USERACTION_TIMEOUT');
        try {
            (new client(self::CONFIG, $fake))->get_transaction_info('MDLabc');
            $this->fail('Expected api_exception');
        } catch (api_exception $e) {
            $this->assertSame('5309', $e->responsecode);
        }
    }

    public function test_invalid_json_throws(): void {
        $transport = new class implements \paygw_waafipay\api\transport {
            /**
             * Return a body that is not JSON.
             *
             * @param string $url
             * @param string $jsonbody
             * @return string
             */
            public function post_json(string $url, string $jsonbody): string {
                return '<html>Bad gateway</html>';
            }
        };
        $this->expectException(api_exception::class);
        (new client(self::CONFIG, $transport))->get_transaction_info('MDLabc');
    }

    /**
     * Phone number cases.
     *
     * @return array
     */
    public static function phone_provider(): array {
        return [
            'already clean' => ['252611111111', '252611111111'],
            'plus and spaces' => ['+252 61 111 1111', '252611111111'],
            'double zero prefix' => ['00252611111111', '252611111111'],
            'local number' => ['0611111111', ''],
            'too short' => ['2526111', ''],
            'letters only' => ['abc', ''],
        ];
    }

    /**
     * @dataProvider phone_provider
     * @param string $input
     * @param string $expected
     */
    public function test_normalise_phone(string $input, string $expected): void {
        $this->assertSame($expected, client::normalise_phone($input));
    }

    public function test_is_approved_ignores_case(): void {
        $this->assertTrue(client::is_approved('APPROVED'));
        $this->assertTrue(client::is_approved('Approved'));
        $this->assertTrue(client::is_approved(' approved '));
        $this->assertFalse(client::is_approved('DECLINED'));
        $this->assertFalse(client::is_approved(null));
    }

    public function test_format_amount(): void {
        $this->assertSame('10.00', client::format_amount(10));
        $this->assertSame('0.10', client::format_amount(0.1));
        $this->assertSame('1234.57', client::format_amount(1234.567));
    }
}
