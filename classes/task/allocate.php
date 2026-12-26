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
 * Allocates the submissions of one workshop.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class allocate extends \core\task\adhoc_task {
    /** @var int Seconds to wait for another allocation of the same workshop. */
    private const LOCK_TIMEOUT = 60;

    /**
     * Queues the task, once per workshop.
     *
     * A task that is already running may have read the submissions before the one that queues it now. The page of
     * the author and the scheduled task look again.
     *
     * @param int $workshopid The workshop instance id.
     */
    public static function queue(int $workshopid): void {
        if (!configuration::is_live($workshopid)) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['workshopid' => $workshopid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskallocate', 'workshopallocation_live');
    }

    /**
     * Runs the allocation.
     *
     * @throws \moodle_exception When another allocation holds the workshop, so that the task is retried.
     */
    public function execute(): void {
        if (!live_allocation::run((int) $this->get_custom_data()->workshopid, self::LOCK_TIMEOUT)) {
            throw new \moodle_exception('locktimeout');
        }
    }
}
