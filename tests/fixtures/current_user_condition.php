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
 * An access restriction that looks at the current user, as one of another plugin may do, and lets only them in.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class current_user_condition extends \core_availability\condition {
    /** @var string The type a restriction names, that of the plugin availability_livecurrentuser. */
    private const TYPE = 'livecurrentuser';

    /**
     * Installs the restriction for the rest of the test.
     */
    public static function install(): void {
        if (!class_exists('availability_' . self::TYPE . '\condition')) {
            class_alias(self::class, 'availability_' . self::TYPE . '\condition');
        }
        set_config('version', 1, 'availability_' . self::TYPE);
        \core_plugin_manager::reset_caches();
    }

    /**
     * Returns the restriction for an activity.
     *
     * @return string The value of the field availability.
     */
    public static function json(): string {
        return json_encode(\core_availability\tree::get_root_json([(object) ['type' => self::TYPE]]));
    }

    #[\Override]
    public function save() {
        return (object) ['type' => self::TYPE];
    }

    #[\Override]
    public function is_available($not, \core_availability\info $info, $grabthelot, $userid) {
        global $USER;

        return ($USER->id == $userid) !== (bool) $not;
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
