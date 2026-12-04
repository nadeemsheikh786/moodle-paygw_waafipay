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

use paygw_waafipay\api\transport;

/**
 * Fake transport that records requests and returns queued responses.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_transport implements transport {
    /** @var array Decoded request bodies, in order. */
    public array $requests = [];
    /** @var string[] URLs called, in order. */
    public array $urls = [];
    /** @var array Responses to return, in order. */
    private array $responses = [];

    /**
     * Queue a response.
     *
     * @param array $params Response params.
     * @param string $code responseCode.
     * @param string $msg responseMsg.
     * @return self
     */
    public function queue(array $params, string $code = '2001', string $msg = 'RCS_SUCCESS'): self {
        $this->responses[] = json_encode([
            'schemaVersion' => '1.0',
            'timestamp' => '2026-12-04 10:00:00',
            'responseId' => '1',
            'responseCode' => $code,
            'errorCode' => $code === '2001' ? '0' : 'E10205',
            'responseMsg' => $msg,
            'params' => $params,
        ]);
        return $this;
    }

    /**
     * Record the request and return the next response.
     *
     * @param string $url
     * @param string $jsonbody
     * @return string
     */
    public function post_json(string $url, string $jsonbody): string {
        $this->urls[] = $url;
        $this->requests[] = json_decode($jsonbody, true);
        if (!$this->responses) {
            throw new \coding_exception('fake_transport: no response queued');
        }
        return array_shift($this->responses);
    }
}
