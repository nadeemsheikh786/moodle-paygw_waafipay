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

use paygw_waafipay\api\client;
use paygw_waafipay\external\start_payment;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_transport.php');
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Integration tests: orders, enrolment on payment, and the start_payment external function.
 *
 * @package    paygw_waafipay
 * @category   test
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_waafipay\order_manager
 * @covers     \paygw_waafipay\external\start_payment
 */
final class order_manager_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Student. */
    private \stdClass $user;
    /** @var int enrol_fee instance id. */
    private int $instanceid;
    /** @var int Payment account id. */
    private int $accountid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        set_config('enrol_plugins_enabled', 'manual,fee');
        \core\plugininfo\paygw::enable_plugin('waafipay', 1);

        $generator = $this->getDataGenerator();
        $account = $generator->get_plugin_generator('core_payment')->create_payment_account();
        $this->accountid = (int)$account->get('id');
        \core_payment\helper::save_payment_gateway((object)[
            'accountid' => $this->accountid,
            'gateway' => 'waafipay',
            'enabled' => 1,
            'config' => json_encode([
                'environment' => 'sandbox',
                'mode' => 'hpp',
                'merchantuid' => 'M1234567',
                'storeid' => '1234567',
                'hppkey' => 'HPP-TEST-KEY-0000000000',
                'apiuserid' => '7654321',
                'apikey' => 'API-TEST-KEY-0000000000',
                'webhooksecret' => 'whsec_test_123',
            ]),
        ]);

        $this->course = $generator->create_course();
        $this->user = $generator->create_user();
        $studentrole = (int)$GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'student']);
        $this->instanceid = (int)enrol_get_plugin('fee')->add_instance($this->course, [
            'cost' => 25,
            'currency' => 'USD',
            'customint1' => $this->accountid,
            'roleid' => $studentrole,
        ]);
    }

    protected function tearDown(): void {
        client::$testtransport = null;
        parent::tearDown();
    }

    /**
     * Create a pending order for the test user.
     *
     * @param float $amount
     * @return \stdClass
     */
    private function create_order(float $amount = 25): \stdClass {
        return order_manager::create_order($this->accountid, 'enrol_fee', 'fee', $this->instanceid,
            (int)$this->user->id, $amount, 'USD', 'hpp');
    }

    public function test_create_order_reference_is_valid_for_waafipay(): void {
        $order = $this->create_order();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10,30}$/', $order->referenceid);
        $this->assertSame(order_manager::STATUS_PENDING, $order->status);
        $this->assertNotSame($order->referenceid, $this->create_order()->referenceid);
    }

    public function test_complete_order_enrols_user_once(): void {
        global $DB;
        $order = $this->create_order();

        $this->assertTrue(order_manager::complete_order($order, '25.00', 'USD', 'TX1'));
        // Second confirmation (for example the webhook after the browser return) changes nothing.
        $this->assertTrue(order_manager::complete_order($order, '25.00', 'USD', 'TX1'));

        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $this->user));
        $this->assertSame(1, $DB->count_records('payments', ['userid' => $this->user->id, 'gateway' => 'waafipay']));
        $record = $DB->get_record('paygw_waafipay', ['id' => $order->id]);
        $this->assertSame(order_manager::STATUS_APPROVED, $record->status);
        $this->assertSame('TX1', $record->waafitransactionid);
        $this->assertNotEmpty($record->paymentid);
    }

    public function test_complete_order_rejects_wrong_amount_or_currency(): void {
        global $DB;
        $order = $this->create_order();

        $this->assertFalse(order_manager::complete_order($order, '1.00', 'USD', 'TX1'));
        $this->assertFalse(order_manager::complete_order($order, '25.00', 'EUR', 'TX1'));
        $this->assertFalse(order_manager::complete_order($order, 'abc', 'USD', 'TX1'));
        $this->assertDebuggingCalledCount(3);

        $this->assertFalse(is_enrolled(\context_course::instance($this->course->id), $this->user));
        $this->assertSame(0, $DB->count_records('payments'));
    }

    public function test_mark_failed_does_not_undo_approved(): void {
        global $DB;
        $order = $this->create_order();
        order_manager::complete_order($order, '25.00', 'USD', 'TX1');
        order_manager::mark_failed($order);
        $this->assertSame(order_manager::STATUS_APPROVED, $DB->get_field('paygw_waafipay', 'status', ['id' => $order->id]));
    }

    public function test_start_payment_hpp_returns_redirect_and_uses_server_amount(): void {
        global $DB;
        $this->setUser($this->user);
        $fake = (new fake_transport())->queue(['hppUrl' => 'https://sandbox.waafipay.com/hpp/abc', 'orderId' => '555']);
        client::$testtransport = $fake;

        $result = start_payment::execute('enrol_fee', 'fee', $this->instanceid, '+252 61 111 1111');
        $result = \core_external\external_api::clean_returnvalue(start_payment::execute_returns(), $result);

        $this->assertTrue($result['success']);
        $this->assertSame('hpp', $result['mode']);
        $this->assertSame('https://sandbox.waafipay.com/hpp/abc', $result['redirecturl']);

        $sp = $fake->requests[0]['serviceParams'];
        $this->assertSame('25.00', $sp['transactionInfo']['amount']);
        $this->assertSame('252611111111', $sp['payerInfo']['subscriptionId']);
        $this->assertStringContainsString('/payment/gateway/waafipay/return.php?ref=', $sp['hppSuccessCallbackUrl']);

        $order = $DB->get_record('paygw_waafipay', ['userid' => $this->user->id], '*', MUST_EXIST);
        $this->assertSame('555', $order->waafiorderid);
        $this->assertSame($order->referenceid, $sp['transactionInfo']['referenceId']);
    }

    public function test_start_payment_adds_surcharge(): void {
        $this->setUser($this->user);
        set_config('surcharge', 10, 'paygw_waafipay');
        $fake = (new fake_transport())->queue(['hppUrl' => 'https://sandbox.waafipay.com/hpp/abc']);
        client::$testtransport = $fake;

        start_payment::execute('enrol_fee', 'fee', $this->instanceid, '252611111111');
        $this->assertSame('27.50', $fake->requests[0]['serviceParams']['transactionInfo']['amount']);
    }

    public function test_start_payment_rejects_invalid_phone_without_api_call(): void {
        $this->setUser($this->user);
        $fake = new fake_transport();
        client::$testtransport = $fake;

        $result = start_payment::execute('enrol_fee', 'fee', $this->instanceid, '0611111111');
        $this->assertFalse($result['success']);
        $this->assertSame([], $fake->requests);
    }

    public function test_start_payment_direct_approved_enrols(): void {
        $this->set_mode('direct');
        $this->setUser($this->user);
        client::$testtransport = (new fake_transport())->queue([
            'state' => 'APPROVED', 'transactionId' => '9001', 'txAmount' => '25.00',
        ]);

        $result = start_payment::execute('enrol_fee', 'fee', $this->instanceid, '252611111111');
        $this->assertTrue($result['success']);
        $this->assertSame('direct', $result['mode']);
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $this->user));
    }

    public function test_start_payment_direct_declined_does_not_enrol(): void {
        global $DB;
        $this->set_mode('direct');
        $this->setUser($this->user);
        client::$testtransport = (new fake_transport())->queue([], '5206', 'Payment Failed (Haraan aan la ogolaan)');

        $result = start_payment::execute('enrol_fee', 'fee', $this->instanceid, '252611111111');
        $this->assertFalse($result['success']);
        $this->assertDebuggingCalled();
        $this->assertFalse(is_enrolled(\context_course::instance($this->course->id), $this->user));
        $this->assertSame(order_manager::STATUS_FAILED,
            $DB->get_field('paygw_waafipay', 'status', ['userid' => $this->user->id]));
    }

    /**
     * Change the checkout mode of the test account.
     *
     * @param string $mode
     */
    private function set_mode(string $mode): void {
        $gateway = \core_payment\account_gateway::get_record(['accountid' => $this->accountid, 'gateway' => 'waafipay']);
        $config = json_decode($gateway->get('config'), true);
        $config['mode'] = $mode;
        $gateway->set('config', json_encode($config));
        $gateway->save();
    }
}
