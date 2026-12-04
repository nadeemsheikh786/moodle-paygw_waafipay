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
 * English strings for paygw_waafipay.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['amountmismatch'] = 'The amount paid does not match the required fee. Please contact the site administrator.';
$string['apierror'] = 'WaafiPay request failed.';
$string['apikey'] = 'API key';
$string['apiuserid'] = 'API user ID';
$string['cleanuporders'] = 'Delete old unfinished WaafiPay orders';
$string['continue'] = 'Pay now';
$string['environment'] = 'Environment';
$string['environment_help'] = 'Use Sandbox with WaafiPay test credentials. Use Live only with production credentials.';
$string['gatewaydescription'] = 'WaafiPay accepts payments from mobile wallets such as EVC Plus, ZAAD and SAHAL.';
$string['gatewayname'] = 'WaafiPay';
$string['hppkey'] = 'HPP key';
$string['invalidorder'] = 'This payment order does not exist or does not belong to you.';
$string['invalidphone'] = 'Enter your wallet number in international format, for example 252611234567.';
$string['live'] = 'Live';
$string['merchantuid'] = 'Merchant UID';
$string['mode'] = 'Checkout mode';
$string['mode_direct'] = 'Direct wallet push (API_PURCHASE)';
$string['mode_help'] = 'Hosted payment page: the payer goes to a WaafiPay page and comes back. Direct wallet push: the payer approves a prompt on the phone and stays in Moodle.';
$string['mode_hpp'] = 'Hosted payment page (HPP_PURCHASE)';
$string['orderdescription'] = 'Payment at {$a}';
$string['paymentdeclined'] = 'The payment was declined or cancelled. Your account was not charged.';
$string['paymentfailed'] = 'The payment could not be started. Please try again later.';
$string['paymentpending'] = 'Your payment is not confirmed yet. Refresh this page in a few minutes.';
$string['paymentsuccessful'] = 'Payment successful.';
$string['phone'] = 'Wallet number';
$string['phone_help'] = 'International format without + or leading zeros, for example 252611234567.';
$string['pluginname'] = 'WaafiPay';
$string['pluginname_desc'] = 'The WaafiPay plugin lets you receive payments from WaafiPay mobile wallets.';
$string['privacy:metadata:paygw_waafipay'] = 'Stores one record for each WaafiPay payment attempt.';
$string['privacy:metadata:paygw_waafipay:amount'] = 'The amount of the payment.';
$string['privacy:metadata:paygw_waafipay:currency'] = 'The currency of the payment.';
$string['privacy:metadata:paygw_waafipay:referenceid'] = 'The order reference sent to WaafiPay.';
$string['privacy:metadata:paygw_waafipay:status'] = 'The status of the payment attempt.';
$string['privacy:metadata:paygw_waafipay:timecreated'] = 'The time the payment attempt started.';
$string['privacy:metadata:paygw_waafipay:userid'] = 'The user who is paying.';
$string['privacy:metadata:paygw_waafipay:waafitransactionid'] = 'The transaction ID returned by WaafiPay.';
$string['privacy:metadata:waafipay'] = 'The plugin sends payment details to WaafiPay to process the payment.';
$string['privacy:metadata:waafipay:amount'] = 'The amount to pay.';
$string['privacy:metadata:waafipay:phone'] = 'The wallet number of the payer.';
$string['processing'] = 'Check your phone and approve the payment. Do not close this window.';
$string['redirecting'] = 'Redirecting to WaafiPay...';
$string['sandbox'] = 'Sandbox';
$string['storeid'] = 'Store ID';
$string['unsupportedcurrency'] = 'WaafiPay does not support the currency {$a}.';
$string['webhooksecret'] = 'Webhook secret';
$string['webhooksecret_help'] = 'The secret that WaafiPay returns when you register the webhook URL. Without it, webhook calls are rejected and payments are confirmed only when the payer returns to Moodle.';
$string['webhookurl'] = 'Webhook URL';
$string['webhookurl_desc'] = 'Register this URL in WaafiPay (WEBHOOK_REGISTER, event type "authorization"): <code>{$a}</code>';
