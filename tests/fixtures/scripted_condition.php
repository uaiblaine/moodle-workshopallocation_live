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

namespace workshopallocation_live\fixtures;

/**
 * An access restriction that lets in whoever a test says, and may do something else while it is asked.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scripted_condition extends \core_availability\condition {
    /** @var string The type a restriction names, that of the plugin availability_livescripted. */
    private const TYPE = 'livescripted';

    /** @var \Closure|null Receives a user id and tells whether that person may enter. */
    private static ?\Closure $answer = null;

    /**
     * Restricts an activity for the rest of the test.
     *
     * @param \workshop $workshop The workshop.
     * @param \Closure $answer Receives a user id and tells whether that person may enter.
     * @param int $sectionid The section to restrict instead, 0 for the activity itself.
     */
    public static function restrict(\workshop $workshop, \Closure $answer, int $sectionid = 0): void {
        global $DB;

        self::$answer = $answer;
        if (!class_exists('availability_' . self::TYPE . '\condition')) {
            class_alias(self::class, 'availability_' . self::TYPE . '\condition');
        }
        set_config('version', 1, 'availability_' . self::TYPE);
        \core_plugin_manager::reset_caches();
        $availability = json_encode(\core_availability\tree::get_root_json([(object) ['type' => self::TYPE]]));
        [$table, $id] = $sectionid ? ['course_sections', $sectionid] : ['course_modules', $workshop->cm->id];
        $DB->set_field($table, 'availability', $availability, ['id' => $id]);
        rebuild_course_cache($workshop->course->id, true);
    }

    #[\Override]
    public function save() {
        return (object) ['type' => self::TYPE];
    }

    #[\Override]
    public function is_available($not, \core_availability\info $info, $grabthelot, $userid) {
        return (self::$answer)((int) $userid) !== (bool) $not;
    }

    #[\Override]
    public function get_description($full, $not, \core_availability\info $info) {
        return '';
    }

    #[\Override]
    protected function get_debug_string() {
        return '';
    }
}
