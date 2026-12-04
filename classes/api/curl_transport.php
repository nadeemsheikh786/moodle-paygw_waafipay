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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Transport that uses Moodle's curl wrapper.
 *
 * Moodle's curl class respects the site proxy settings and the
 * curl security blocklist, so we use it instead of raw curl_* calls.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class curl_transport implements transport {
    /** @var int Timeout in seconds. A direct wallet purchase waits for the payer to approve on the phone. */
    private int $timeout;

    /**
     * Constructor.
     *
     * @param int $timeout Request timeout in seconds.
     */
    public function __construct(int $timeout = 90) {
        $this->timeout = $timeout;
    }

    /**
     * Send a POST request with a JSON body.
     *
     * @param string $url Full endpoint URL.
     * @param string $jsonbody Encoded JSON request body.
     * @return string Raw response body.
     * @throws api_exception When the HTTP call fails.
     */
    public function post_json(string $url, string $jsonbody): string {
        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/json', 'Accept: application/json']);
        $response = $curl->post($url, $jsonbody, [
            'CURLOPT_TIMEOUT' => $this->timeout,
            'CURLOPT_CONNECTTIMEOUT' => 10,
        ]);

        if ($curl->get_errno()) {
            throw new api_exception('Connection error: ' . $curl->error);
        }
        $info = $curl->get_info();
        $status = (int)($info['http_code'] ?? 0);
        if ($status < 200 || $status >= 300) {
            throw new api_exception('Unexpected HTTP status ' . $status);
        }
        return (string)$response;
    }
}
