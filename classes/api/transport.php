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

namespace paygw_waafipay\api;

/**
 * Sends a JSON body to WaafiPay and returns the raw response body.
 *
 * The interface exists so that unit tests can replace the network call.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface transport {
    /**
     * Send a POST request with a JSON body.
     *
     * @param string $url Full endpoint URL.
     * @param string $jsonbody Encoded JSON request body.
     * @return string Raw response body.
     * @throws api_exception When the HTTP call fails.
     */
    public function post_json(string $url, string $jsonbody): string;
}
