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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');

/**
 * Settings form.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2023 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
    /**
     * Defines the fields.
     *
     * They follow {@see \workshop_random_allocator_form}, less the two options that make no sense when
     * every submission starts an allocation: removing the current allocations, which would discard the
     * reviews already assigned, and assessing without a submission.
     */
    public function definition() {
        $mform = $this->_form;
        $workshop = $this->_customdata['workshop'];

        $label = get_string('enabled', 'workshopallocation_live');
        $mform->addElement('checkbox', 'enabled', $label, get_string('enabledinfo', 'workshopallocation_live'));
        $mform->addHelpButton('enabled', 'enabled', 'workshopallocation_live');

        // Number of reviews.
        $group = [];
        $options = \workshop_random_allocator::available_numofreviews_list();
        $group[] = $mform->createElement('select', 'numofreviews', '', $options);
        $mform->setDefault('numofreviews', get_config('workshopallocation_random', 'numofreviews'));
        $options = [
            \workshop_random_allocator_setting::NUMPER_SUBMISSION => get_string('numperauthor', 'workshopallocation_random'),
            \workshop_random_allocator_setting::NUMPER_REVIEWER => get_string('numperreviewer', 'workshopallocation_random'),
        ];
        $group[] = $mform->createElement('select', 'numper', '', $options);
        $mform->setDefault('numper', \workshop_random_allocator_setting::NUMPER_REVIEWER);
        $label = get_string('numofreviews', 'workshopallocation_random');
        $mform->addGroup($group, 'groupnumofreviews', $label, [' '], false);

        $label = get_string('atleastone', 'workshopallocation_live');
        $mform->addElement('checkbox', 'atleastone', $label, get_string('atleastoneinfo', 'workshopallocation_live'));
        $mform->setDefault('atleastone', 1);
        $mform->hideIf('atleastone', 'numper', 'neq', \workshop_random_allocator_setting::NUMPER_SUBMISSION);

        // Group mode.
        $groupmode = groups_get_activity_groupmode($workshop->cm, $workshop->course);
        $grouplabel = match ((int) $groupmode) {
            VISIBLEGROUPS => get_string('groupsvisible', 'group'),
            SEPARATEGROUPS => get_string('groupsseparate', 'group'),
            default => get_string('groupsnone', 'group'),
        };
        $mform->addElement('static', 'groupmode', get_string('groupmode', 'group'), $grouplabel);

        // Exclude same group.
        if ($groupmode == VISIBLEGROUPS) {
            $label = get_string('excludesamegroup', 'workshopallocation_random');
            $mform->addElement('checkbox', 'excludesamegroup', $label);
            $mform->setDefault('excludesamegroup', 0);
        } else {
            $mform->addElement('hidden', 'excludesamegroup', 0);
            $mform->setType('excludesamegroup', PARAM_BOOL);
            $mform->setConstant('excludesamegroup', 0);
        }

        // Self-assessment.
        $label = get_string('addselfassessment', 'workshopallocation_random');
        if (empty($workshop->useselfassessment)) {
            $content = get_string('selfassessmentdisabled', 'workshop');
            $mform->addElement('static', 'addselfassessmentinfo', $label, $content);
        } else {
            $mform->addElement('checkbox', 'addselfassessment', $label);
        }

        $this->add_action_buttons();
    }

    /**
     * Refuses a number of reviews the two menus do not offer.
     *
     * A menu exports nothing when the posted value is not one of its options.
     *
     * @param array $data The submitted data.
     * @param array $files The uploaded files.
     * @return array The errors by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset($data['numofreviews'], $data['numper'])) {
            $errors['groupnumofreviews'] = get_string('invalidnum', 'error');
        }
        return $errors;
    }
}
