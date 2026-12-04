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

use paygw_waafipay\webhook\handler;
use paygw_waafipay\webhook\signature;

/**
 * Tests for the webhook handler.
 *
 * @package    paygw_waafipay
 * @category   test
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_waafipay\webhook\handler
 */
final class webhook_handler_test extends \advanced_testcase {
    /** @var string Secret saved in the account. */
    private const SECRET = 'whsec_test_123';
    /** @var int Fixed clock. */
    private const NOW = 1764800000;

    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Student. */
    private \stdClass $user;
    /** @var \stdClass Pending order. */
    private \stdClass $order;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        set_config('enrol_plugins_enabled', 'manual,fee');
        \core\plugininfo\paygw::enable_plugin('waafipay', 1);
        $generator = $this->getDataGenerator();
        $account = $generator->get_plugin_generator('core_payment')->create_payment_account();
        \core_payment\helper::save_payment_gateway((object)[
            'accountid' => $account->get('id'),
            'gateway' => 'waafipay',
            'enabled' => 1,
            'config' => json_encode(['merchantuid' => 'M1', 'storeid' => '1', 'hppkey' => 'k', 'webhooksecret' => self::SECRET]),
        ]);
        $this->course = $generator->create_course();
        $this->user = $generator->create_user();
        $instanceid = (int)enrol_get_plugin('fee')->add_instance($this->course, [
            'cost' => 25, 'currency' => 'USD', 'customint1' => $account->get('id'),
            'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student']),
        ]);
        $this->order = order_manager::create_order((int)$account->get('id'), 'enrol_fee', 'fee', $instanceid,
            (int)$this->user->id, 25, 'USD', 'hpp');
    }

    /**
     * Build a signed call.
     *
     * @param array $payload
     * @param string|null $secret Secret to sign with.
     * @return array [status, body]
     */
    private function send(array $payload, ?string $secret = self::SECRET): array {
        $body = json_encode($payload);
        $ts = (string)self::NOW;
        $sig = signature::sign($secret, $ts, 'evt_1', $body);
        return handler::handle($body, $ts, 'evt_1', $sig, self::NOW);
    }

    /**
     * Webhook payload for the test order.
     *
     * @param string $event
     * @param string $status
     * @param string $amount
     * @return array
     */
    private function payload(string $event, string $status, string $amount = '25.00'): array {
        return [
            'event' => $event,
            'merchant_uid' => 'M1',
            'payment' => [
                'transaction_id' => 'TX77',
                'reference_id' => $this->order->referenceid,
                'amount' => $amount,
                'currency' => 'USD',
                'status' => $status,
            ],
        ];
    }

    public function test_test_ping_is_accepted_without_signature(): void {
        $this->assertSame([200, 'ok'], handler::handle('{"event":"webhook.test"}', '', '', ''));
    }

    public function test_approved_event_enrols_user(): void {
        $this->assertSame([200, 'completed'], $this->send($this->payload('authorization', 'APPROVED')));
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $this->user));
        // Retries with the same event are harmless.
        $this->assertSame([200, 'completed'], $this->send($this->payload('authorization', 'APPROVED')));
    }

    public function test_wrong_secret_is_rejected(): void {
        $this->assertSame([401, 'invalid signature'], $this->send($this->payload('authorization', 'APPROVED'), 'other'));
        $this->assertFalse(is_enrolled(\context_course::instance($this->course->id), $this->user));
    }

    public function test_declined_event_marks_failed(): void {
        global $DB;
        $this->assertSame(200, $this->send($this->payload('declined', 'DECLINED'))[0]);
        $this->assertSame(order_manager::STATUS_FAILED, $DB->get_field('paygw_waafipay', 'status', ['id' => $this->order->id]));
    }

    public function test_unknown_reference_is_ignored(): void {
        $payload = $this->payload('authorization', 'APPROVED');
        $payload['payment']['reference_id'] = 'SOMEOTHERSYSTEM1';
        $this->assertSame([200, 'ignored'], $this->send($payload));
    }

    public function test_invalid_json(): void {
        $this->assertSame(400, handler::handle('not json', '', '', '')[0]);
    }
}
