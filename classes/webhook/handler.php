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

namespace paygw_waafipay\webhook;

use core_payment\helper as payment_helper;
use paygw_waafipay\order_manager;

/**
 * Handles one WaafiPay webhook call. Kept apart from webhook.php so it can be unit tested.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class handler {
    /**
     * Process a webhook.
     *
     * @param string $rawbody Raw request body.
     * @param string $timestamp X-Webhook-Timestamp header.
     * @param string $eventid X-Webhook-Event-Id header.
     * @param string $sig X-Webhook-Signature header.
     * @param int|null $now Current time, for tests.
     * @return array [int HTTP status, string body]
     */
    public static function handle(string $rawbody, string $timestamp, string $eventid, string $sig,
            ?int $now = null): array {
        $payload = json_decode($rawbody, true);
        if (!is_array($payload)) {
            return [400, 'invalid json'];
        }

        $event = (string)($payload['event'] ?? '');

        // The registration test ping is not signed and must get HTTP 200 within 1 second.
        if ($event === 'webhook.test') {
            return [200, 'ok'];
        }

        $payment = is_array($payload['payment'] ?? null) ? $payload['payment'] : [];
        $reference = (string)($payment['reference_id'] ?? '');
        $order = ($reference !== '' && ctype_alnum($reference)) ? order_manager::get_by_reference($reference) : null;
        if (!$order) {
            // Not one of our orders (for example another system on the same merchant).
            // Acknowledge, so WaafiPay stops retrying.
            return [200, 'ignored'];
        }

        try {
            $config = payment_helper::get_gateway_configuration($order->component, $order->paymentarea,
                (int)$order->itemid, 'waafipay');
        } catch (\moodle_exception $e) {
            return [200, 'gateway disabled'];
        }

        // The secret belongs to the payment account of the order, so we can check it only now.
        if (!signature::verify((string)($config['webhooksecret'] ?? ''), $timestamp, $eventid, $rawbody, $sig, $now)) {
            return [401, 'invalid signature'];
        }

        $status = strtoupper((string)($payment['status'] ?? ''));

        if ($event === 'authorization' && $status === 'APPROVED') {
            $done = order_manager::complete_order($order, (string)($payment['amount'] ?? ''),
                (string)($payment['currency'] ?? ''), (string)($payment['transaction_id'] ?? ''));
            return [200, $done ? 'completed' : 'amount mismatch'];
        }

        if (in_array($event, ['declined', 'void'], true) || in_array($status, ['DECLINED', 'FAILED', 'CANCELLED'], true)) {
            order_manager::mark_failed($order);
        }
        return [200, 'ok'];
    }
}
