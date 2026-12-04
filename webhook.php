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
 * WaafiPay webhook endpoint.
 *
 * Register this URL with WEBHOOK_REGISTER (event type "authorization")
 * and save the returned secret in the payment account settings.
 * The call is server to server and is authenticated by its HMAC signature.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../config.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    die();
}

// The signature covers the exact bytes WaafiPay sent, so pass the raw body.
[$code, $text] = \paygw_waafipay\webhook\handler::handle(
    (string)file_get_contents('php://input'),
    (string)($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? ''),
    (string)($_SERVER['HTTP_X_WEBHOOK_EVENT_ID'] ?? ''),
    (string)($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')
);

http_response_code($code);
header('Content-Type: text/plain; charset=utf-8');
echo $text;
