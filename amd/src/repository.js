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
 * AJAX calls for the WaafiPay payment gateway.
 *
 * @module     paygw_waafipay/repository
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Create an order on the server and start the payment.
 *
 * @param {string} component Component that owns the item
 * @param {string} paymentArea Payment area in the component
 * @param {number} itemId Item id in the payment area
 * @param {string} phone Payer wallet number
 * @returns {Promise<{success: boolean, mode: string, redirecturl: string, message: string}>}
 */
export const startPayment = (component, paymentArea, itemId, phone) => Ajax.call([{
    methodname: 'paygw_waafipay_start_payment',
    args: {
        component,
        paymentarea: paymentArea,
        itemid: itemId,
        phone,
    },
}])[0];
