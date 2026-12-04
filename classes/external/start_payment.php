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

namespace paygw_waafipay\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use core_payment\helper as payment_helper;
use paygw_waafipay\api\api_exception;
use paygw_waafipay\api\client;
use paygw_waafipay\gateway;
use paygw_waafipay\order_manager;

/**
 * Starts a WaafiPay payment for the current user.
 *
 * The cost is never taken from the browser. It is read from the payable
 * item on the server, and the surcharge is added here.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_payment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'component' => new external_value(PARAM_COMPONENT, 'Component'),
            'paymentarea' => new external_value(PARAM_AREA, 'Payment area in the component'),
            'itemid' => new external_value(PARAM_INT, 'Item id in the payment area'),
            'phone' => new external_value(PARAM_RAW_TRIMMED, 'Payer wallet number'),
        ]);
    }

    /**
     * Create the order and start the payment.
     *
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @param string $phone
     * @return array
     */
    public static function execute(string $component, string $paymentarea, int $itemid, string $phone): array {
        global $USER, $SITE;

        [
            'component' => $component,
            'paymentarea' => $paymentarea,
            'itemid' => $itemid,
            'phone' => $phone,
        ] = self::validate_parameters(self::execute_parameters(), [
            'component' => $component,
            'paymentarea' => $paymentarea,
            'itemid' => $itemid,
            'phone' => $phone,
        ]);
        self::validate_context(\context_system::instance());

        $phone = client::normalise_phone($phone);
        if ($phone === '') {
            return self::result(false, '', '', get_string('invalidphone', 'paygw_waafipay'));
        }

        $config = payment_helper::get_gateway_configuration($component, $paymentarea, $itemid, 'waafipay');
        $payable = payment_helper::get_payable($component, $paymentarea, $itemid);
        $currency = $payable->get_currency();
        if (!in_array($currency, gateway::get_supported_currencies(), true)) {
            return self::result(false, '', '', get_string('unsupportedcurrency', 'paygw_waafipay', $currency));
        }
        $surcharge = payment_helper::get_gateway_surcharge('waafipay');
        $amount = payment_helper::get_rounded_cost($payable->get_amount(), $currency, $surcharge);
        $mode = ($config['mode'] ?? gateway::MODE_HPP) === gateway::MODE_DIRECT ? gateway::MODE_DIRECT : gateway::MODE_HPP;
        $description = get_string('orderdescription', 'paygw_waafipay', format_string($SITE->shortname));

        $order = order_manager::create_order($payable->get_account_id(), $component, $paymentarea, $itemid,
            (int)$USER->id, $amount, $currency, $mode);
        $api = client::make($config);

        try {
            if ($mode === gateway::MODE_HPP) {
                $returnurl = new \moodle_url('/payment/gateway/waafipay/return.php', ['ref' => $order->referenceid]);
                $params = $api->hpp_purchase($order->referenceid, $amount, $currency, $phone, $description,
                    $returnurl->out(false), $returnurl->out(false));
                order_manager::set_waafi_orderid($order, isset($params['orderId']) ? (string)$params['orderId'] : null);
                return self::result(true, $mode, (string)$params['hppUrl'], '');
            }

            // Direct wallet push: the call returns after the payer answers on the phone.
            $params = $api->api_purchase($order->referenceid, $amount, $currency, $phone, $description);
            if (client::is_approved($params['state'] ?? null)) {
                $paid = (string)($params['txAmount'] ?? client::format_amount($amount));
                $done = order_manager::complete_order($order, $paid, $currency, (string)($params['transactionId'] ?? ''));
                if ($done) {
                    $url = payment_helper::get_success_url($component, $paymentarea, $itemid);
                    return self::result(true, $mode, $url->out(false), get_string('paymentsuccessful', 'paygw_waafipay'));
                }
                return self::result(false, $mode, '', get_string('amountmismatch', 'paygw_waafipay'));
            }
            order_manager::mark_failed($order);
            return self::result(false, $mode, '', get_string('paymentdeclined', 'paygw_waafipay'));
        } catch (api_exception $e) {
            order_manager::mark_failed($order);
            debugging('paygw_waafipay: ' . $e->debuginfo, DEBUG_DEVELOPER);
            return self::result(false, $mode, '', get_string('paymentfailed', 'paygw_waafipay'));
        }
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the payment started or completed'),
            'mode' => new external_value(PARAM_ALPHA, 'hpp or direct'),
            'redirecturl' => new external_value(PARAM_URL, 'Where to send the browser next', VALUE_DEFAULT, ''),
            'message' => new external_value(PARAM_TEXT, 'Message for the user'),
        ]);
    }

    /**
     * Build a return value.
     *
     * @param bool $success
     * @param string $mode
     * @param string $redirecturl
     * @param string $message
     * @return array
     */
    private static function result(bool $success, string $mode, string $redirecturl, string $message): array {
        return ['success' => $success, 'mode' => $mode, 'redirecturl' => $redirecturl, 'message' => $message];
    }
}
