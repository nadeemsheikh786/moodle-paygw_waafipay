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
 * WaafiPay content in the payment gateways modal.
 *
 * Asks for the wallet number, then either redirects to the WaafiPay hosted
 * page or waits while the payer approves the prompt on the phone.
 *
 * @module     paygw_waafipay/gateways_modal
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Repository from './repository';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Templates from 'core/templates';
import {getString} from 'core/str';

/**
 * Process the payment. Called by core_payment when the user picks WaafiPay.
 *
 * @param {string} component Component that owns the item
 * @param {string} paymentArea Payment area in the component
 * @param {number} itemId Item id in the payment area
 * @param {string} description Description of the payment (not used, the server builds its own)
 * @returns {Promise<string>} Resolves with a success message, rejects with an error message
 */
export const process = async(component, paymentArea, itemId, description) => { // eslint-disable-line no-unused-vars
    const modal = await ModalSaveCancel.create({
        title: getString('gatewayname', 'paygw_waafipay'),
        body: Templates.render('paygw_waafipay/phone_form', {}),
        buttons: {save: getString('continue', 'paygw_waafipay')},
        show: true,
        removeOnClose: true,
    });

    return new Promise((resolve, reject) => {
        let busy = false;

        // Like core paygw_paypal, closing the modal without paying leaves the promise pending.
        modal.getRoot().on(ModalEvents.save, async(e) => {
            e.preventDefault();
            if (busy) {
                return;
            }
            const input = modal.getRoot()[0].querySelector('[data-region="paygw-waafipay-phone"]');
            const phone = input ? input.value.trim() : '';
            if (!phone) {
                input?.focus();
                return;
            }

            busy = true;
            modal.setButtonDisabled('save', true);
            modal.setButtonDisabled('cancel', true);
            modal.setBody(Templates.render('paygw_waafipay/waiting', {
                message: await getString('processing', 'paygw_waafipay'),
            }));

            try {
                const result = await Repository.startPayment(component, paymentArea, itemId, phone);
                if (!result.success) {
                    modal.destroy();
                    reject(result.message);
                    return;
                }
                if (result.mode === 'hpp') {
                    // Keep the modal open; the browser leaves the page.
                    modal.setBody(Templates.render('paygw_waafipay/waiting', {
                        message: await getString('redirecting', 'paygw_waafipay'),
                    }));
                    window.location.href = result.redirecturl;
                    return;
                }
                modal.destroy();
                resolve(result.message);
            } catch (error) {
                modal.destroy();
                reject(error.message || error);
            }
        });
    });
};
