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

namespace paygw_waafipay\privacy;

use core_payment\privacy\paygw_provider;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for paygw_waafipay.
 *
 * The plugin stores order rows linked to a user, and it sends the payer's
 * wallet number to WaafiPay. It does not store the wallet number.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        paygw_provider {

    /**
     * Describe the data this plugin stores and sends.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('paygw_waafipay', [
            'userid' => 'privacy:metadata:paygw_waafipay:userid',
            'referenceid' => 'privacy:metadata:paygw_waafipay:referenceid',
            'amount' => 'privacy:metadata:paygw_waafipay:amount',
            'currency' => 'privacy:metadata:paygw_waafipay:currency',
            'status' => 'privacy:metadata:paygw_waafipay:status',
            'waafitransactionid' => 'privacy:metadata:paygw_waafipay:waafitransactionid',
            'timecreated' => 'privacy:metadata:paygw_waafipay:timecreated',
        ], 'privacy:metadata:paygw_waafipay');

        $collection->add_external_location_link('waafipay', [
            'phone' => 'privacy:metadata:waafipay:phone',
            'amount' => 'privacy:metadata:waafipay:amount',
        ], 'privacy:metadata:waafipay');

        return $collection;
    }

    /**
     * Export the WaafiPay data for one payment.
     *
     * @param \context $context
     * @param array $subcontext
     * @param \stdClass $payment Row from the payments table.
     */
    public static function export_payment_data(\context $context, array $subcontext, \stdClass $payment) {
        global $DB;

        $record = $DB->get_record('paygw_waafipay', ['paymentid' => $payment->id]);
        if (!$record) {
            return;
        }
        $subcontext[] = get_string('gatewayname', 'paygw_waafipay');
        writer::with_context($context)->export_data($subcontext, (object)[
            'referenceid' => $record->referenceid,
            'transactionid' => $record->waafitransactionid,
            'status' => $record->status,
        ]);
    }

    /**
     * Delete the WaafiPay data for the given payments.
     *
     * @param string $paymentsql SQL that selects payment ids.
     * @param array $paymentparams
     */
    public static function delete_data_for_payment_sql(string $paymentsql, array $paymentparams) {
        global $DB;
        $DB->delete_records_select('paygw_waafipay', "paymentid IN ({$paymentsql})", $paymentparams);
    }
}
