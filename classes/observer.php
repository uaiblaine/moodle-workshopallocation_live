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

namespace workshopallocation_live;

use workshopallocation_live\task\allocate;

/**
 * Event observers.
 *
 * They queue a task. The allocation never runs inside the request that saves a submission: its author must
 * neither wait for it nor see it fail.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2023 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A submission was saved.
     *
     * @param \mod_workshop\event\assessable_uploaded $event The event.
     */
    public static function assessable_uploaded(\mod_workshop\event\assessable_uploaded $event): void {
        self::queue($event);
    }

    /**
     * A submission was deleted, and those who had to assess it lost their work.
     *
     * An allocation that ran at the same moment may have given it to somebody after core deleted its assessments.
     *
     * @param \mod_workshop\event\submission_deleted $event The event.
     */
    public static function submission_deleted(\mod_workshop\event\submission_deleted $event): void {
        global $DB;

        $DB->delete_records('workshop_assessments', ['submissionid' => $event->objectid]);
        self::queue($event);
    }

    /**
     * The workshop changed its phase, by hand or at the submissions deadline.
     *
     * @param \core\event\base $event One of the two events of mod_workshop.
     */
    public static function phase_switched(\core\event\base $event): void {
        self::queue($event);
    }

    /**
     * Queues the allocation of the workshop of an event.
     *
     * @param \core\event\base $event The event, in the context of the activity.
     */
    private static function queue(\core\event\base $event): void {
        global $DB;

        $workshopid = $DB->get_field('course_modules', 'instance', ['id' => $event->contextinstanceid]);
        if ($workshopid) {
            allocate::queue((int) $workshopid);
        }
    }
}
