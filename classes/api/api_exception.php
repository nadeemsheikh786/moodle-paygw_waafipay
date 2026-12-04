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
 * Error raised when WaafiPay cannot be reached or returns an error code.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /** @var string WaafiPay responseCode, empty for transport errors. */
    public string $responsecode;

    /**
     * Constructor.
     *
     * @param string $message Technical message (never shown to students).
     * @param string $responsecode WaafiPay responseCode, if any.
     */
    public function __construct(string $message, string $responsecode = '') {
        $this->responsecode = $responsecode;
        parent::__construct('apierror', 'paygw_waafipay', '', null, $message);
    }
}
