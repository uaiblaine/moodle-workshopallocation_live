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

/**
 * Functions of the upgrade steps.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Makes the workshops set up with the original plugin count the reviews per reviewer.
 *
 * The original plugin counted per submission unless the teacher changed it, and that gives some participants two
 * submissions with one review configured. The option "atleastone" tells the workshops saved since then, whose
 * teachers have seen both ways explained: those are left as they are.
 *
 * @return int How many workshops were changed.
 */
function workshopallocation_live_count_per_reviewer(): int {
    global $DB;

    // The values of workshop_random_allocator_setting, which an upgrade must not load.
    $persubmission = 1;
    $perreviewer = 2;

    $changed = 0;
    $records = $DB->get_recordset('workshopallocation_live', null, 'id', 'id, settings');
    foreach ($records as $record) {
        $settings = json_decode((string) $record->settings);
        if (isset($settings->atleastone) || ($settings->numper ?? 0) != $persubmission) {
            continue;
        }
        $settings->numper = $perreviewer;
        $settings->atleastone = true;
        $DB->set_field('workshopallocation_live', 'settings', json_encode($settings), ['id' => $record->id]);
        $changed++;
    }
    $records->close();
    return $changed;
}
