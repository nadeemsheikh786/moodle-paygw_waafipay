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

namespace paygw_waafipay\task;

use paygw_waafipay\order_manager;

/**
 * Deletes unfinished orders that are older than 30 days.
 *
 * Approved orders are linked to a payment and are kept. Pending and failed
 * orders hold a user id but no payment, so the payment privacy API cannot
 * reach them. This task keeps that personal data short-lived.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_orders extends \core\task\scheduled_task {
    /** @var int Age in seconds after which unfinished orders are deleted. */
    const MAX_AGE = 30 * DAYSECS;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('cleanuporders', 'paygw_waafipay');
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        global $DB;
        $DB->delete_records_select(
            order_manager::TABLE,
            'status <> :approved AND timecreated < :cutoff',
            ['approved' => order_manager::STATUS_APPROVED, 'cutoff' => time() - self::MAX_AGE]
        );
    }
}
