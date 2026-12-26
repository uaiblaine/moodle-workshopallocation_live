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

use core\hook\output\before_footer_html_generation;
use workshopallocation_live\local\configuration;
use workshopallocation_live\local\live_allocation;
use workshopallocation_live\local\participant;
use workshopallocation_live\output\panel;

/**
 * Hook callbacks.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Adds the panel to the page where participants see their own submission.
     *
     * Core has no place for it there, so the panel is printed at the end of the page and the script takes it to
     * the top of the main region.
     *
     * @param before_footer_html_generation $hook The hook.
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE, $USER;

        if ($PAGE->pagetype !== 'mod-workshop-submission' || !$PAGE->cm || !isloggedin() || isguestuser()) {
            return;
        }
        if ($PAGE->url->param('edit') || optional_param('delete', false, PARAM_BOOL)) {
            return;
        }
        if (!configuration::form_data($PAGE->cm->instance)->enabled) {
            return;
        }

        $workshop = live_allocation::load($PAGE->cm->instance);
        // The page also shows the submissions of others, to their reviewers and to teachers.
        $submissionid = (int) $PAGE->url->param('id');
        if ($submissionid && !self::is_own_submission($submissionid, $workshop->id, $USER->id)) {
            return;
        }
        $participant = new participant($workshop, $USER->id);
        if ($participant->state === participant::NOTHING) {
            return;
        }

        $panel = new panel($participant, true);
        $hook->add_html($hook->renderer->render_from_template(
            'workshopallocation_live/panel',
            ['cmid' => $PAGE->cm->id] + $panel->export_for_template($hook->renderer)
        ));
        $PAGE->requires->js_call_amd('workshopallocation_live/panel', 'init');
    }

    /**
     * Tells whether a submission belongs to a user.
     *
     * @param int $submissionid The submission id.
     * @param int $workshopid The workshop instance id.
     * @param int $userid The user id.
     * @return bool
     */
    private static function is_own_submission(int $submissionid, int $workshopid, int $userid): bool {
        global $DB;

        return $DB->record_exists(
            'workshop_submissions',
            ['id' => $submissionid, 'workshopid' => $workshopid, 'authorid' => $userid, 'example' => 0]
        );
    }
}
