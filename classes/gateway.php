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

/**
 * The gateway class for the WaafiPay payment gateway.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gateway extends \core_payment\gateway {
    /** @var string Checkout through the WaafiPay Hosted Payment Page. */
    const MODE_HPP = 'hpp';
    /** @var string Checkout with a direct push to the payer's mobile wallet. */
    const MODE_DIRECT = 'direct';

    /**
     * Currencies this gateway accepts.
     *
     * WaafiPay merchant accounts settle in USD.
     *
     * @return string[]
     */
    public static function get_supported_currencies(): array {
        return ['USD'];
    }

    /**
     * Add the gateway settings to the payment account form.
     *
     * @param \core_payment\form\account_gateway $form
     */
    public static function add_configuration_to_gateway_form(\core_payment\form\account_gateway $form): void {
        $mform = $form->get_mform();

        $mform->addElement('select', 'environment', get_string('environment', 'paygw_waafipay'), [
            'sandbox' => get_string('sandbox', 'paygw_waafipay'),
            'live' => get_string('live', 'paygw_waafipay'),
        ]);
        $mform->addHelpButton('environment', 'environment', 'paygw_waafipay');

        $mform->addElement('select', 'mode', get_string('mode', 'paygw_waafipay'), [
            self::MODE_HPP => get_string('mode_hpp', 'paygw_waafipay'),
            self::MODE_DIRECT => get_string('mode_direct', 'paygw_waafipay'),
        ]);
        $mform->addHelpButton('mode', 'mode', 'paygw_waafipay');

        $mform->addElement('text', 'merchantuid', get_string('merchantuid', 'paygw_waafipay'));
        $mform->setType('merchantuid', PARAM_ALPHANUMEXT);

        $mform->addElement('text', 'storeid', get_string('storeid', 'paygw_waafipay'));
        $mform->setType('storeid', PARAM_INT);
        $mform->hideIf('storeid', 'mode', 'neq', self::MODE_HPP);

        $mform->addElement('passwordunmask', 'hppkey', get_string('hppkey', 'paygw_waafipay'));
        $mform->setType('hppkey', PARAM_RAW_TRIMMED);
        $mform->hideIf('hppkey', 'mode', 'neq', self::MODE_HPP);

        $mform->addElement('text', 'apiuserid', get_string('apiuserid', 'paygw_waafipay'));
        $mform->setType('apiuserid', PARAM_ALPHANUMEXT);
        $mform->hideIf('apiuserid', 'mode', 'neq', self::MODE_DIRECT);

        $mform->addElement('passwordunmask', 'apikey', get_string('apikey', 'paygw_waafipay'));
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->hideIf('apikey', 'mode', 'neq', self::MODE_DIRECT);

        $mform->addElement('passwordunmask', 'webhooksecret', get_string('webhooksecret', 'paygw_waafipay'));
        $mform->setType('webhooksecret', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('webhooksecret', 'webhooksecret', 'paygw_waafipay');
    }

    /**
     * Validate the gateway settings.
     *
     * @param \core_payment\form\account_gateway $form
     * @param \stdClass $data
     * @param array $files
     * @param array $errors Form errors (passed by reference).
     */
    public static function validate_gateway_form(\core_payment\form\account_gateway $form,
            \stdClass $data, array $files, array &$errors): void {
        if (empty($data->enabled)) {
            return;
        }
        $required = ['merchantuid'];
        if (($data->mode ?? self::MODE_HPP) === self::MODE_DIRECT) {
            $required = array_merge($required, ['apiuserid', 'apikey']);
        } else {
            $required = array_merge($required, ['storeid', 'hppkey']);
        }
        foreach ($required as $field) {
            if (empty($data->$field)) {
                $errors['enabled'] = get_string('gatewaycannotbeenabled', 'payment');
                return;
            }
        }
    }
}
