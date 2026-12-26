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
 * Live allocation method of the workshop activity.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2023 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use workshopallocation_live\local\configuration;
use workshopallocation_live\output\overview;
use workshopallocation_live\settings_form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/workshop/allocation/lib.php');

/**
 * Live allocator.
 *
 * This class only edits the settings: {@see \workshopallocation_live\local\live_allocation} allocates.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2023 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workshop_live_allocator implements workshop_allocator {
    /** @var workshop The workshop. */
    protected $workshop;

    /** @var settings_form|null The settings form, null when the workshop refuses late submissions. */
    protected $mform = null;

    /**
     * Initialises the allocator.
     *
     * @param workshop $workshop The workshop.
     */
    public function __construct(workshop $workshop) {
        $this->workshop = $workshop;
    }

    /**
     * Prepares or processes the settings form.
     *
     * The caller, mod/workshop/allocation.php, has already required mod/workshop:allocate.
     *
     * @return workshop_allocation_result
     */
    public function init() {
        global $PAGE;

        $result = new workshop_allocation_result($this);
        $result->set_status(workshop_allocation_result::STATUS_VOID);
        if (!$this->workshop->latesubmissions) {
            return $result;
        }

        $this->mform = new settings_form($PAGE->url, ['workshop' => $this->workshop]);
        if ($this->mform->is_cancelled()) {
            redirect($this->workshop->view_url());
        } else if ($data = $this->mform->get_data()) {
            $message = configuration::save($this->workshop->id, $data) ? 'resultenabled' : 'resultdisabled';
            $result->set_status(
                workshop_allocation_result::STATUS_CONFIGURED,
                get_string($message, 'workshopallocation_live')
            );
        } else if (configuration::exists($this->workshop->id)) {
            $this->mform->set_data(configuration::form_data($this->workshop->id));
        }
        return $result;
    }

    /**
     * Returns the summary and the settings form, or what to change in the workshop before using it.
     *
     * @return string HTML
     */
    public function ui() {
        global $PAGE;

        $output = $PAGE->get_renderer('mod_workshop');

        $html = $output->container_start('live-allocator');
        if ($this->mform) {
            if (configuration::is_live($this->workshop->id)) {
                $overview = new overview($this->workshop);
                $html .= $output->render_from_template(
                    'workshopallocation_live/overview',
                    $overview->export_for_template($output)
                );
            }
            $html .= $this->mform->render();
        } else {
            $message = get_string('latesubmissionsdisabled', 'workshopallocation_live', get_string('latesubmissions', 'workshop'));
            $html .= $output->notification($message, \core\output\notification::NOTIFY_INFO, false);
            if (has_capability('moodle/course:manageactivities', $this->workshop->context)) {
                $url = new moodle_url('/course/modedit.php', ['update' => $this->workshop->cm->id, 'return' => 1]);
                $html .= $output->action_link($url, get_string('workshopsettings', 'workshopallocation_live'));
            }
        }
        $html .= $output->container_end();

        return $html;
    }

    /**
     * Deletes the settings of a workshop that is being deleted.
     *
     * @param int $workshopid The workshop instance id.
     */
    public static function delete_instance($workshopid) {
        global $DB;

        $DB->delete_records(configuration::TABLE, ['workshopid' => $workshopid]);
    }
}
