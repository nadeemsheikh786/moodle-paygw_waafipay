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
 * Site-wide settings for the WaafiPay payment gateway.
 *
 * Credentials are stored per payment account (see classes/gateway.php).
 * Only the common gateway settings, such as the surcharge, live here.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'paygw_waafipay_settings',
        '',
        get_string('pluginname_desc', 'paygw_waafipay')
    ));
    $webhookurl = (new moodle_url('/payment/gateway/waafipay/webhook.php'))->out(false);
    $settings->add(new admin_setting_description(
        'paygw_waafipay/webhookurl',
        get_string('webhookurl', 'paygw_waafipay'),
        get_string('webhookurl_desc', 'paygw_waafipay', $webhookurl)
    ));
    \core_payment\helper::add_common_gateway_settings($settings, 'paygw_waafipay');
}
