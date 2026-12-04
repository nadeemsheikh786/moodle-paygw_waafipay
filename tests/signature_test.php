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

use paygw_waafipay\webhook\signature;

/**
 * Unit tests for webhook signature checks.
 *
 * @package    paygw_waafipay
 * @category   test
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_waafipay\webhook\signature
 */
final class signature_test extends \basic_testcase {
    /** @var string Secret. */
    private const SECRET = 'whsec_test_123';
    /** @var string Body. */
    private const BODY = '{"event":"authorization","payment":{"reference_id":"MDLabc","status":"APPROVED"}}';

    public function test_known_vector(): void {
        // Computed outside PHP: printf '%s' '1733300000.evt_1.{body}' | openssl dgst -sha256 -hmac whsec_test_123.
        $expected = '01c99cd5ffcf4edba7d5c532c9b444b746a6bbae01bab58586b539b908ef6c2f';
        $this->assertSame($expected, signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY));
    }

    public function test_valid_signature_passes(): void {
        $sig = signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY);
        $this->assertTrue(signature::verify(self::SECRET, '1733300000', 'evt_1', self::BODY, $sig, 1733300100));
        $this->assertTrue(signature::verify(self::SECRET, '1733300000', 'evt_1', self::BODY, strtoupper($sig), 1733300100));
    }

    public function test_changed_body_fails(): void {
        $sig = signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY);
        $tampered = str_replace('APPROVED', 'APPROVED ', self::BODY);
        $this->assertFalse(signature::verify(self::SECRET, '1733300000', 'evt_1', $tampered, $sig, 1733300100));
    }

    public function test_reencoded_json_fails(): void {
        // Decoding and encoding again changes the bytes, so the raw body must be used.
        $sig = signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY);
        $reencoded = json_encode(json_decode(self::BODY, true), JSON_PRETTY_PRINT);
        $this->assertFalse(signature::verify(self::SECRET, '1733300000', 'evt_1', $reencoded, $sig, 1733300100));
    }

    public function test_old_timestamp_fails(): void {
        $sig = signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY);
        $this->assertFalse(signature::verify(self::SECRET, '1733300000', 'evt_1', self::BODY, $sig, 1733300000 + 301));
    }

    public function test_missing_values_fail(): void {
        $sig = signature::sign(self::SECRET, '1733300000', 'evt_1', self::BODY);
        $this->assertFalse(signature::verify('', '1733300000', 'evt_1', self::BODY, $sig, 1733300000));
        $this->assertFalse(signature::verify(self::SECRET, 'abc', 'evt_1', self::BODY, $sig, 1733300000));
        $this->assertFalse(signature::verify(self::SECRET, '1733300000', '', self::BODY, $sig, 1733300000));
        $this->assertFalse(signature::verify(self::SECRET, '1733300000', 'evt_1', self::BODY, '', 1733300000));
    }
}
