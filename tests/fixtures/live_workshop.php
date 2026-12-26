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

use workshopallocation_live\local\configuration;
use workshopallocation_live\task\allocate;

/**
 * Builds a workshop with live allocation and submits work to it as its participants do.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait live_workshop {
    /**
     * Creates a workshop in the assessment phase that accepts late submissions and allocates them.
     *
     * @param array $workshop Fields of the workshop module.
     * @param array $settings Fields of the live allocation form.
     * @return \workshop
     */
    protected function create_live_workshop(array $workshop = [], array $settings = []): \workshop {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module(
            'workshop',
            $workshop + ['course' => $course->id, 'latesubmissions' => 1]
        );
        $workshop = $this->load_workshop($instance->id);
        $workshop->switch_phase(\workshop::PHASE_ASSESSMENT);
        configuration::save($instance->id, (object) ($settings + [
            'enabled' => 1,
            'numofreviews' => 1,
            'numper' => \workshop_random_allocator_setting::NUMPER_REVIEWER,
        ]));
        $this->run_allocations();
        return $workshop;
    }

    /**
     * Runs the queued allocations, as cron does.
     */
    protected function run_allocations(): void {
        $this->runAdhocTasks(allocate::class);
    }

    /**
     * Submits work as several participants, one after the other, with an allocation after each.
     *
     * @param \workshop $workshop The workshop.
     * @param array $users The authors.
     */
    protected function submit_in_turn(\workshop $workshop, array $users): void {
        foreach ($users as $user) {
            $this->submit($workshop, $user);
            $this->run_allocations();
        }
    }

    /**
     * Creates a group in the course of a workshop.
     *
     * @param \workshop $workshop The workshop.
     * @param array $members The user records.
     * @param int $visibility One of the GROUPS_VISIBILITY_ constants.
     * @return int The group id.
     */
    protected function create_group(\workshop $workshop, array $members, int $visibility = GROUPS_VISIBILITY_ALL): int {
        $group = $this->getDataGenerator()->create_group(['courseid' => $workshop->course->id, 'visibility' => $visibility]);
        foreach ($members as $member) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }
        return $group->id;
    }

    /**
     * Takes a capability away from a participant.
     *
     * @param \workshop $workshop The workshop.
     * @param \stdClass $user The participant.
     * @param string $capability The capability.
     */
    protected function prohibit(\workshop $workshop, \stdClass $user, string $capability): void {
        $context = \core\context\course::instance($workshop->course->id);
        $role = $this->getDataGenerator()->create_role();
        assign_capability($capability, CAP_PROHIBIT, $role, $context);
        role_assign($role, $user->id, $context);
        $this->assertFalse(has_capability($capability, $workshop->context, $user));
    }

    /**
     * Counts the submissions each user assesses, and the reviewers of each user.
     *
     * @param \workshop $workshop The workshop.
     * @param array $users The user records.
     * @return array Two lists of numbers, in the order of the users.
     */
    protected function loads(\workshop $workshop, array $users): array {
        $assesses = $assessedby = array_fill_keys(array_column($users, 'id'), 0);
        foreach ($workshop->get_allocations() as $allocation) {
            $assesses[$allocation->reviewerid]++;
            $assessedby[$allocation->authorid]++;
        }
        return [array_values($assesses), array_values($assessedby)];
    }

    /**
     * Loads a workshop as core's pages do.
     *
     * @param int $id The workshop instance id.
     * @return \workshop
     */
    protected function load_workshop(int $id): \workshop {
        global $DB;

        $record = $DB->get_record('workshop', ['id' => $id], '*', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($record, 'workshop');
        return new \workshop($record, $cm, $course);
    }

    /**
     * Enrols students in the course of a workshop.
     *
     * @param \workshop $workshop The workshop.
     * @param int $count How many.
     * @return array The user records.
     */
    protected function create_students(\workshop $workshop, int $count): array {
        $students = [];
        for ($i = 0; $i < $count; $i++) {
            $students[] = $this->getDataGenerator()->create_and_enrol($workshop->course, 'student');
        }
        return $students;
    }

    /**
     * Submits work as a participant, through the web service, and checks that it was accepted.
     *
     * @param \workshop $workshop The workshop.
     * @param \stdClass $user The author.
     * @return int The submission id.
     */
    protected function submit(\workshop $workshop, \stdClass $user): int {
        global $DB;

        $this->setUser($user);
        $result = \mod_workshop_external::add_submission($workshop->id, 'Work of ' . $user->username, 'Text', FORMAT_HTML);
        $this->assertTrue($result['status']);
        $this->assertTrue($DB->record_exists('workshop_submissions', ['id' => $result['submissionid'], 'authorid' => $user->id]));
        return $result['submissionid'];
    }

    /**
     * Lists the allocations of a workshop.
     *
     * @param \workshop $workshop The workshop.
     * @return array Sorted "reviewer id > author id" strings, one per allocation.
     */
    protected function allocations(\workshop $workshop): array {
        $pairs = array_map(fn($row) => "$row->reviewerid > $row->authorid", array_values($workshop->get_allocations()));
        sort($pairs);
        return $pairs;
    }

    /**
     * Lists every allocation in which each user reviews all the others.
     *
     * @param array $users The user records.
     * @return array In the format of {@see self::allocations()}.
     */
    protected function everyone_reviews_everyone(array $users): array {
        $pairs = [];
        foreach ($users as $reviewer) {
            foreach ($users as $author) {
                if ($reviewer->id != $author->id) {
                    $pairs[] = "$reviewer->id > $author->id";
                }
            }
        }
        sort($pairs);
        return $pairs;
    }
}
