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

namespace workshopallocation_live\task;

use workshopallocation_live\local\configuration;
use workshopallocation_live\local\live_allocation;

/**
 * Looks for participants who are still waiting for something to assess.
 *
 * It covers the changes no event tells the plugin about: groups, enrolments, access restrictions, a deadline that
 * was extended, an activity that was shown.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_waiting extends \core\task\scheduled_task {
    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskcheckwaiting', 'workshopallocation_live');
    }

    /**
     * Runs the allocation of each workshop in use.
     */
    public function execute(): void {
        foreach (configuration::live_workshops() as $workshopid) {
            try {
                // A workshop that is being allocated at this moment does not need a check.
                live_allocation::run((int) $workshopid, 0);
            } catch (\Throwable $e) {
                mtrace("Workshop $workshopid: " . $e->getMessage());
            }
        }
    }
}
