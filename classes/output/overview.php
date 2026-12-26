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

namespace workshopallocation_live\output;

use workshopallocation_live\local\configuration;
use workshopallocation_live\local\roster;

/**
 * The summary a teacher sees above the settings: who was left out, and who received too many.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview implements \renderable, \templatable {
    /** @var int How many names each line shows. A large class can have thousands. */
    private const NAMES = 20;

    /** @var int How many participants the summary is about. */
    public readonly int $participants;

    /** @var array Participants with nothing to assess, user ids. */
    public readonly array $idle;

    /** @var array Participants with more submissions than configured, the number by user id. */
    public readonly array $overloaded;

    /** @var array Authors whose submission has no reviewer, user ids. */
    public readonly array $unreviewed;

    /** @var array Submission id by author id. */
    private readonly array $submissions;

    /**
     * Reads the situation of a workshop, for the current user.
     *
     * @param \workshop $workshop The workshop.
     */
    public function __construct(
        /** @var \workshop The workshop. */
        private \workshop $workshop,
    ) {
        $settings = configuration::form_data($workshop->id);
        $number = (int) ($settings->numofreviews ?? 0);
        $perreviewer = ($settings->numper ?? 0) == \workshop_random_allocator_setting::NUMPER_REVIEWER;

        $roster = new roster($workshop);
        $roster->load_participants();
        $groups = $this->groups_in_sight($roster);
        $reviewers = self::in_sight($roster, array_keys($roster->reviewers), $groups);
        $authors = self::in_sight($roster, array_keys($roster->authors), $groups);

        $this->submissions = $roster->submissions;
        // With zero reviews nobody is waiting for anything, and there is nothing to say.
        $this->participants = $number ? count(array_unique([...$reviewers, ...$authors])) : 0;
        $this->idle = array_values(array_filter($reviewers, fn($userid) => !$roster->assesses($userid)));
        $this->unreviewed = array_values(array_filter($authors, fn($userid) => !$roster->reviewers_of($userid)));
        // Counting per submission, there is no number that a participant should not pass.
        $overloaded = [];
        foreach ($perreviewer ? $reviewers : [] as $userid) {
            if ($roster->assesses($userid) > $number) {
                $overloaded[$userid] = $roster->assesses($userid);
            }
        }
        $this->overloaded = $overloaded;
    }

    /**
     * Returns the groups whose members the current user may see here, or null for everybody.
     *
     * With separate groups those are the user's own, as in \workshop::check_group_membership(), which asks the
     * database for each person. The roster has the hidden groups too. Without the right to see them, one that hides its
     * members from each other, or itself, counts for nothing: a list of names would tell who else is in it.
     *
     * @param roster $roster The participants.
     * @return array|null Group ids.
     */
    private function groups_in_sight(roster $roster): ?array {
        global $DB, $USER;

        if (
            $roster->group_mode() != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->workshop->context)
        ) {
            return null;
        }
        $own = $roster->groupsof[$USER->id] ?? [];
        if (!$own || has_capability('moodle/course:viewhiddengroups', $this->workshop->context->get_course_context())) {
            return $own;
        }
        [$ownsql, $params] = $DB->get_in_or_equal($own);
        [$shownsql, $shown] = $DB->get_in_or_equal([GROUPS_VISIBILITY_ALL, GROUPS_VISIBILITY_MEMBERS]);
        return $DB->get_fieldset_select('groups', 'id', "id $ownsql AND visibility $shownsql", [...$params, ...$shown]);
    }

    /**
     * Keeps the people who are in one of some groups.
     *
     * @param roster $roster The participants.
     * @param array $userids User ids.
     * @param array|null $groups Group ids, null to keep everybody.
     * @return array User ids.
     */
    private static function in_sight(roster $roster, array $userids, ?array $groups): array {
        return $groups === null
            ? $userids
            : array_filter($userids, fn($userid) => (bool) array_intersect($roster->groupsof[$userid] ?? [], $groups));
    }

    /**
     * Exports the summary for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $lines = array_values(array_filter([
            $this->line(get_string('overviewidle', 'workshopallocation_live', count($this->idle)), $this->idle),
            $this->line(
                get_string('overviewoverloaded', 'workshopallocation_live', count($this->overloaded)),
                array_keys($this->overloaded)
            ),
            $this->line(
                get_string('overviewunreviewed', 'workshopallocation_live', count($this->unreviewed)),
                $this->unreviewed
            ),
        ]));
        return [
            'hasparticipants' => $this->participants > 0,
            'participants' => $this->participants,
            'lines' => $lines,
            'haslines' => (bool) $lines,
            'manualurl' => $this->workshop->allocation_url('manual')->out(false),
        ];
    }

    /**
     * Exports one line of the summary.
     *
     * @param string $title The title, with the number of people.
     * @param array $userids User ids.
     * @return array|null Null when there is nobody.
     */
    private function line(string $title, array $userids): ?array {
        return !$userids ? null : [
            'title' => $title,
            'people' => $this->people($userids),
            'more' => max(0, count($userids) - self::NAMES),
        ];
    }

    /**
     * Returns the first people of a list, by name, each with a link to their submission.
     *
     * @param array $userids User ids.
     * @return array Each with the keys name, url, number and last.
     */
    private function people(array $userids): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(array_slice($userids, 0, self::NAMES), SQL_PARAMS_NAMED);
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        [$sort, $sortparams] = users_order_by_sql('u');
        $users = $DB->get_records_sql("SELECT u.id, $fields FROM {user} u WHERE u.id $insql ORDER BY $sort", $params + $sortparams);
        $people = [];
        foreach ($users as $user) {
            $people[] = [
                'name' => fullname($user),
                'url' => $this->workshop->submission_url($this->submissions[$user->id])->out(false),
                'number' => $this->overloaded[$user->id] ?? 0,
                'last' => false,
            ];
        }
        $people[array_key_last($people)]['last'] = true;
        return $people;
    }
}
