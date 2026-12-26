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

namespace workshopallocation_live\local;

use workshopallocation_live\task\allocate;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');

/**
 * The live allocation settings of one workshop, one row of {workshopallocation_live}.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class configuration {
    /** @var string The table that holds the settings. */
    public const TABLE = 'workshopallocation_live';

    /**
     * Tells whether the settings of a workshop were ever saved.
     *
     * @param int $workshopid The workshop instance id.
     * @return bool
     */
    public static function exists(int $workshopid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, ['workshopid' => $workshopid]);
    }

    /**
     * Reads the settings as the form shows them.
     *
     * Settings saved by the original plugin do not have the option to give everyone something to assess. It counts
     * as on, which is how the form shows it.
     *
     * @param int $workshopid The workshop instance id.
     * @return \stdClass The field enabled, and those of the random allocation once they have been saved.
     */
    public static function form_data(int $workshopid): \stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['workshopid' => $workshopid]);
        $data = $record ? json_decode((string) $record->settings) : null;
        if (!$data instanceof \stdClass) {
            $data = new \stdClass();
        }
        $data->enabled = $record && $record->enabled;
        $data->atleastone ??= true;
        return $data;
    }

    /**
     * Saves the settings of a workshop, and allocates what is waiting when it is in the assessment phase.
     *
     * @param int $workshopid The workshop instance id.
     * @param \stdClass $data The validated data of {@see \workshopallocation_live\settings_form}.
     * @return bool Whether live allocation is now enabled.
     */
    public static function save(int $workshopid, \stdClass $data): bool {
        global $DB;

        $enabled = !empty($data->enabled);
        $record = (object) [
            'workshopid' => $workshopid,
            'enabled' => (int) $enabled,
            'settings' => json_encode([
                'numofreviews' => (int) $data->numofreviews,
                'numper' => (int) $data->numper,
                'excludesamegroup' => !empty($data->excludesamegroup),
                'addselfassessment' => !empty($data->addselfassessment),
                // Counting per reviewer already does it. The form hides the option then, and offers it ticked later.
                'atleastone' => !empty($data->atleastone)
                    || $data->numper == \workshop_random_allocator_setting::NUMPER_REVIEWER,
            ]),
        ];
        $record->id = $DB->get_field(self::TABLE, 'id', ['workshopid' => $workshopid]);
        if ($record->id) {
            $DB->update_record(self::TABLE, $record);
        } else {
            unset($record->id);
            $DB->insert_record(self::TABLE, $record);
        }
        allocate::queue($workshopid);
        return $enabled;
    }

    /**
     * Tells whether a workshop allocates its submissions now.
     *
     * @param int $workshopid The workshop instance id.
     * @return bool
     */
    public static function is_live(int $workshopid): bool {
        global $DB;

        [$from, $params] = self::live_workshops_sql();
        return $DB->record_exists_sql("SELECT w.id $from AND w.id = :workshopid", $params + ['workshopid' => $workshopid]);
    }

    /**
     * Lists the workshops that allocate their submissions now, those of finished courses left out.
     *
     * Many workshops stay in the assessment phase for ever after their course.
     *
     * @return array Workshop instance ids.
     */
    public static function live_workshops(): array {
        global $DB;

        [$from, $params] = self::live_workshops_sql();
        return $DB->get_fieldset_sql(
            "SELECT w.id $from AND (c.enddate = 0 OR c.enddate > :enddate) ORDER BY w.id",
            $params + ['enddate' => $params['now']]
        );
    }

    /**
     * Builds the condition for a workshop to allocate now.
     *
     * Live allocation is enabled, late submissions are accepted, and the workshop is in the assessment phase,
     * before its deadline: after it nobody could assess what they receive. The course and the activity are
     * visible: nobody could open what they receive, nor be notified of it. When one of these changes, the
     * scheduled task finds the workshop again.
     *
     * @return array The SQL from FROM on, ending in a condition, and its parameters.
     */
    private static function live_workshops_sql(): array {
        return [
            "FROM {workshopallocation_live} l
             JOIN {workshop} w ON w.id = l.workshopid
             JOIN {course} c ON c.id = w.course
             JOIN {modules} m ON m.name = 'workshop'
             JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = w.id
            WHERE l.enabled = 1 AND w.latesubmissions = 1 AND w.phase = :phase
                  AND (w.assessmentend = 0 OR w.assessmentend > :now)
                  AND c.visible = 1 AND cm.visible = 1 AND cm.deletioninprogress = 0",
            [
                'phase' => \workshop::PHASE_ASSESSMENT,
                'now' => \core\di::get(\core\clock::class)->time(),
            ],
        ];
    }

    /**
     * Tells whether each participant who submitted gets something to assess.
     *
     * @param int $workshopid The workshop instance id.
     * @return bool
     */
    public static function gives_everyone_work(int $workshopid): bool {
        return (bool) self::form_data($workshopid)->atleastone;
    }

    /**
     * Returns the settings to run the random allocation with.
     *
     * @param \workshop $workshop The workshop.
     * @return \workshop_random_allocator_setting
     * @throws \coding_exception When the stored settings lack a number or hold one core does not know.
     */
    public static function allocator_settings(\workshop $workshop): \workshop_random_allocator_setting {
        $data = self::form_data($workshop->id);
        // The workshop may have stopped accepting self-assessments after these settings were saved.
        $data->addselfassessment = !empty($data->addselfassessment) && $workshop->useselfassessment;
        return \workshop_random_allocator_setting::instance_from_object($data);
    }
}
