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

/**
 * Landing page after the WaafiPay Hosted Payment Page.
 *
 * The query string from WaafiPay is NOT trusted. The page asks WaafiPay
 * for the real status (HPP_GETTRANINFO) before it delivers anything.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use core_payment\helper as payment_helper;
use paygw_waafipay\api\api_exception;
use paygw_waafipay\api\client;
use paygw_waafipay\order_manager;

require_once(__DIR__ . '/../../../config.php');

$ref = required_param('ref', PARAM_ALPHANUM);

require_login(null, false);

$order = order_manager::get_by_reference($ref);
if (!$order || (int)$order->userid !== (int)$USER->id) {
    throw new moodle_exception('invalidorder', 'paygw_waafipay');
}

$successurl = payment_helper::get_success_url($order->component, $order->paymentarea, (int)$order->itemid);

if ($order->status === order_manager::STATUS_PENDING) {
    try {
        $config = payment_helper::get_gateway_configuration($order->component, $order->paymentarea,
            (int)$order->itemid, 'waafipay');
        $info = client::make($config)->get_transaction_info($order->referenceid);
        $status = $info['status'] ?? ($info['tranStatusDesc'] ?? null);
        if (client::is_approved($status)) {
            $paid = (string)($info['tranAmount'] ?? ($info['amount'] ?? ''));
            $currency = (string)($info['currency'] ?? $order->currency);
            order_manager::complete_order($order, $paid, $currency, (string)($info['transactionId'] ?? ''));
        } else if (in_array(strtolower((string)$status), ['declined', 'failed', 'cancelled'], true)) {
            order_manager::mark_failed($order);
        }
    } catch (api_exception $e) {
        // Leave the order pending. The webhook can still complete it.
        debugging('paygw_waafipay: ' . $e->debuginfo, DEBUG_DEVELOPER);
    }
    $order = order_manager::get_by_reference($ref);
}

switch ($order->status) {
    case order_manager::STATUS_APPROVED:
        redirect($successurl, get_string('paymentsuccessful', 'paygw_waafipay'), 0, notification::NOTIFY_SUCCESS);
        break;
    case order_manager::STATUS_FAILED:
        redirect($successurl, get_string('paymentdeclined', 'paygw_waafipay'), 0, notification::NOTIFY_ERROR);
        break;
    default:
        redirect($successurl, get_string('paymentpending', 'paygw_waafipay'), 0, notification::NOTIFY_INFO);
}
