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

use core_payment\helper as payment_helper;
use paygw_waafipay\api\client;

/**
 * Creates WaafiPay orders and completes them exactly once.
 *
 * A payment can be confirmed by three paths: the direct wallet call, the
 * browser return from the hosted page, and the webhook. They can race, so
 * completion runs under a lock and is idempotent.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order_manager {
    /** @var string Table name. */
    const TABLE = 'paygw_waafipay';

    /** @var string Order is created, payment not confirmed. */
    const STATUS_PENDING = 'pending';
    /** @var string Payment confirmed and order delivered. */
    const STATUS_APPROVED = 'approved';
    /** @var string Payment declined, cancelled or failed. */
    const STATUS_FAILED = 'failed';

    /**
     * Create a pending order with a new random reference.
     *
     * @param int $accountid Payment account id.
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @param int $userid
     * @param float $amount Amount including surcharge.
     * @param string $currency
     * @param string $mode "hpp" or "direct".
     * @return \stdClass The new order record.
     */
    public static function create_order(int $accountid, string $component, string $paymentarea, int $itemid,
            int $userid, float $amount, string $currency, string $mode): \stdClass {
        global $DB;

        $now = time();
        $order = (object)[
            'accountid' => $accountid,
            'component' => $component,
            'paymentarea' => $paymentarea,
            'itemid' => $itemid,
            'userid' => $userid,
            // Letters and digits only, 23 characters: valid for every WaafiPay service.
            'referenceid' => 'MDL' . bin2hex(random_bytes(10)),
            'amount' => client::format_amount($amount),
            'currency' => $currency,
            'mode' => $mode,
            'status' => self::STATUS_PENDING,
            'paymentid' => null,
            'waafiorderid' => null,
            'waafitransactionid' => null,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $order->id = $DB->insert_record(self::TABLE, $order);
        return $order;
    }

    /**
     * Find an order by its reference.
     *
     * @param string $referenceid
     * @return \stdClass|null
     */
    public static function get_by_reference(string $referenceid): ?\stdClass {
        global $DB;
        $order = $DB->get_record(self::TABLE, ['referenceid' => $referenceid]);
        return $order ?: null;
    }

    /**
     * Store WaafiPay identifiers on an order.
     *
     * @param \stdClass $order
     * @param string|null $waafiorderid
     */
    public static function set_waafi_orderid(\stdClass $order, ?string $waafiorderid): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)[
            'id' => $order->id,
            'waafiorderid' => $waafiorderid,
            'timemodified' => time(),
        ]);
    }

    /**
     * Mark an order as failed, unless it is already approved.
     *
     * @param \stdClass $order
     */
    public static function mark_failed(\stdClass $order): void {
        global $DB;
        $DB->set_field_select(self::TABLE, 'status', self::STATUS_FAILED,
            'id = :id AND status = :pending', ['id' => $order->id, 'pending' => self::STATUS_PENDING]);
    }

    /**
     * Complete an order after WaafiPay confirmed the payment.
     *
     * Safe to call more than once: only the first call saves the payment
     * and delivers the order. Later calls return true without changes.
     *
     * @param \stdClass $order Order record (may be stale; it is re-read under the lock).
     * @param string $paidamount Amount WaafiPay reports as paid.
     * @param string $paidcurrency Currency WaafiPay reports.
     * @param string $transactionid WaafiPay transaction id.
     * @return bool True when the order is (now or already) approved.
     * @throws \moodle_exception When the lock is not available.
     */
    public static function complete_order(\stdClass $order, string $paidamount, string $paidcurrency,
            string $transactionid): bool {
        global $DB;

        $factory = \core\lock\lock_config::get_lock_factory('paygw_waafipay');
        $lock = $factory->get_lock('order_' . $order->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }

        try {
            $current = $DB->get_record(self::TABLE, ['id' => $order->id], '*', MUST_EXIST);
            if ($current->status === self::STATUS_APPROVED) {
                return true;
            }
            if (!self::amount_matches($current, $paidamount, $paidcurrency)) {
                debugging("paygw_waafipay: amount mismatch for {$current->referenceid}: " .
                    "expected {$current->amount} {$current->currency}, got {$paidamount} {$paidcurrency}", DEBUG_DEVELOPER);
                return false;
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                $paymentid = payment_helper::save_payment(
                    (int)$current->accountid,
                    $current->component,
                    $current->paymentarea,
                    (int)$current->itemid,
                    (int)$current->userid,
                    (float)$current->amount,
                    $current->currency,
                    'waafipay'
                );
                $DB->update_record(self::TABLE, (object)[
                    'id' => $current->id,
                    'paymentid' => $paymentid,
                    'status' => self::STATUS_APPROVED,
                    'waafitransactionid' => $transactionid,
                    'timemodified' => time(),
                ]);
                payment_helper::deliver_order($current->component, $current->paymentarea, (int)$current->itemid,
                    $paymentid, (int)$current->userid);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                // Roll back the payment record so a retry (for example the webhook) can deliver again.
                $transaction->rollback($e);
            }
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Compare the paid amount and currency with the order.
     *
     * @param \stdClass $order
     * @param string $paidamount
     * @param string $paidcurrency
     * @return bool
     */
    public static function amount_matches(\stdClass $order, string $paidamount, string $paidcurrency): bool {
        if (!is_numeric($paidamount)) {
            return false;
        }
        return client::format_amount((float)$paidamount) === client::format_amount((float)$order->amount)
            && strcasecmp($paidcurrency, $order->currency) === 0;
    }
}
