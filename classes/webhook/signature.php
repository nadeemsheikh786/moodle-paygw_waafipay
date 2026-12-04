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

namespace paygw_waafipay\webhook;

/**
 * Verifies the HMAC-SHA256 signature on WaafiPay webhook calls.
 *
 * Signed string: "{X-Webhook-Timestamp}.{X-Webhook-Event-Id}.{raw body}".
 * The signature is a lowercase hex HMAC-SHA256 with the webhook secret.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signature {
    /** @var int Maximum age of a webhook timestamp, in seconds. */
    const TOLERANCE = 300;

    /**
     * Check a webhook signature.
     *
     * @param string $secret Webhook secret from WEBHOOK_REGISTER.
     * @param string $timestamp X-Webhook-Timestamp header (Unix seconds).
     * @param string $eventid X-Webhook-Event-Id header.
     * @param string $rawbody Raw request body, exactly as received.
     * @param string $signature X-Webhook-Signature header.
     * @param int|null $now Current time, for tests.
     * @return bool True when the signature is valid and the timestamp is fresh.
     */
    public static function verify(string $secret, string $timestamp, string $eventid, string $rawbody,
            string $signature, ?int $now = null): bool {
        if ($secret === '' || $signature === '' || $eventid === '' || !ctype_digit($timestamp)) {
            return false;
        }
        $now = $now ?? time();
        if (abs($now - (int)$timestamp) > self::TOLERANCE) {
            return false;
        }
        $expected = self::sign($secret, $timestamp, $eventid, $rawbody);
        return hash_equals($expected, strtolower(trim($signature)));
    }

    /**
     * Compute the expected signature.
     *
     * @param string $secret
     * @param string $timestamp
     * @param string $eventid
     * @param string $rawbody
     * @return string Lowercase hex digest.
     */
    public static function sign(string $secret, string $timestamp, string $eventid, string $rawbody): string {
        return hash_hmac('sha256', $timestamp . '.' . $eventid . '.' . $rawbody, $secret);
    }
}
