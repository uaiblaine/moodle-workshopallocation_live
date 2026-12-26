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

namespace workshopallocation_live\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use workshopallocation_live\local\live_allocation;
use workshopallocation_live\local\participant;
use workshopallocation_live\output\panel;

/**
 * Looks for something to assess for the current user, who has just submitted.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_work extends external_api {
    /** @var int Seconds a request waits for another allocation of the same workshop. The page asks again. */
    private const LOCK_TIMEOUT = 5;

    /** @var int Seconds after which the lock of a request that died is free again, on a site that keeps its locks in a table. */
    private const LOCK_LIFETIME = MINSECS;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the workshop'),
        ]);
    }

    /**
     * Allocates what is missing in the workshop and says what the current user has to do.
     *
     * Only somebody who is waiting starts an allocation. For anybody else this is a read of their own state.
     *
     * @param int $cmid The course module id of the workshop.
     * @return array The context of the template panel.
     */
    public static function execute(int $cmid): array {
        global $PAGE, $USER;

        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        self::validate_context(\core\context\module::instance($cmid));
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'workshop');
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }

        $workshop = live_allocation::load($cm->instance);
        require_capability('mod/workshop:peerassess', $workshop->context);

        $participant = new participant($workshop, $USER->id);
        $busy = false;
        if ($participant->state === participant::WAITING) {
            $busy = !self::search($workshop->id);
            $participant = new participant($workshop, $USER->id);
        }
        return (new panel($participant, $busy))->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * Runs the allocation for the current user, one request at a time.
     *
     * A request may wait seconds for the workshop, and once it closes the session nothing keeps the requests of one
     * person in line: they would hold a web worker each. While one of them waits, the others are answered at once.
     *
     * @param int $workshopid The workshop instance id.
     * @return bool False when the workshop, or another request of the user, is busy.
     */
    private static function search(int $workshopid): bool {
        global $USER;

        $lock = \core\lock\lock_config::get_lock_factory('workshopallocation_live')
            ->get_lock("user_$USER->id", 0, self::LOCK_LIFETIME);
        if (!$lock) {
            return false;
        }
        try {
            // The wait must not hold the other pages of this user.
            \core\session\manager::write_close();
            return live_allocation::has_just_run($workshopid) || live_allocation::run($workshopid, self::LOCK_TIMEOUT);
        } finally {
            $lock->release();
        }
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'What the user has to do'),
            'searching' => new external_value(PARAM_BOOL, 'Whether to ask again, because the workshop was busy'),
            'saved' => new external_value(PARAM_RAW, 'When the user submitted, plain text'),
            'label' => new external_value(PARAM_RAW, 'The label, plain text'),
            'title' => new external_value(PARAM_RAW, 'The title, plain text'),
            'description' => new external_value(PARAM_RAW, 'The description, plain text'),
            'url' => new external_value(PARAM_URL, 'The page where the user goes on'),
            'button' => new external_value(PARAM_RAW, 'The text of the button, plain, empty when there is nothing to do'),
        ]);
    }
}
