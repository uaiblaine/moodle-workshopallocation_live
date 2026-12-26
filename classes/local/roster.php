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

/**
 * Who submitted, who can assess and who already assesses whom in a workshop.
 *
 * It holds ids only. An allocation runs after each submission, and loading user records for a class of thousands
 * was most of its cost.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class roster {
    /** @var array Submission id by author id, one submission per author. */
    public array $submissions = [];

    /** @var array Authors whose submission may receive reviewers, as keys. */
    public array $authors = [];

    /** @var array Participants who have submitted and may assess, as keys. */
    public array $reviewers = [];

    /** @var array The authors each reviewer assesses, author ids as keys, by reviewer id. Self-assessments excluded. */
    public array $assessing = [];

    /**
     * @var array The reviewers of each author, reviewer ids as keys, by author id. Self-assessments excluded, and
     *      reviewers who left before they assessed: nobody would ever assess that submission.
     */
    public array $assessedby = [];

    /** @var array Authors who already have a self-assessment, as keys. */
    public array $selfassessing = [];

    /** @var array|null Group ids by user id, null when the workshop does not use groups. */
    public ?array $groupsof = null;

    /**
     * Reads the submissions and the current allocations.
     *
     * @param \workshop $workshop The workshop.
     */
    public function __construct(
        /** @var \workshop The workshop. */
        private \workshop $workshop,
    ) {
        global $DB;

        // One person who saves twice at the same moment has two submissions, since core has no unique index on
        // workshop and author. The older one counts.
        $conditions = ['workshopid' => $workshop->id, 'example' => 0];
        $records = $DB->get_recordset('workshop_submissions', $conditions, 'id', 'id, authorid');
        foreach ($records as $record) {
            $this->submissions[$record->authorid] ??= (int) $record->id;
        }
        $records->close();

        $left = $this->reviewers_who_left();
        $records = $DB->get_recordset_sql(
            "SELECT a.reviewerid, s.authorid
               FROM {workshop_submissions} s
               JOIN {workshop_assessments} a ON a.submissionid = s.id
              WHERE s.workshopid = :workshopid AND s.example = 0",
            ['workshopid' => $workshop->id]
        );
        foreach ($records as $record) {
            if ($record->reviewerid == $record->authorid) {
                $this->selfassessing[$record->authorid] = true;
            } else {
                $this->assessing[$record->reviewerid][$record->authorid] = true;
                if (!isset($left[$record->reviewerid][$record->authorid])) {
                    $this->assessedby[$record->authorid][$record->reviewerid] = true;
                }
            }
        }
        $records->close();
    }

    /**
     * Lists the allocations of people who can no longer assess: they left the course, or their account is suspended.
     *
     * What they already assessed stays.
     *
     * @return array Author ids as keys, by reviewer id.
     */
    private function reviewers_who_left(): array {
        global $DB;

        [$enrolled, $params] = get_enrolled_sql($this->workshop->context, '', 0, true);
        $records = $DB->get_recordset_sql(
            "SELECT a.reviewerid, s.authorid
               FROM {workshop_submissions} s
               JOIN {workshop_assessments} a ON a.submissionid = s.id
               JOIN {user} u ON u.id = a.reviewerid
              WHERE s.workshopid = :workshopid AND s.example = 0 AND a.grade IS NULL
                    AND (u.suspended = 1 OR u.id NOT IN ($enrolled))",
            $params + ['workshopid' => $this->workshop->id]
        );
        $left = [];
        foreach ($records as $record) {
            $left[$record->reviewerid][$record->authorid] = true;
        }
        $records->close();
        return $left;
    }

    /**
     * Reads who may take part and their groups. The caller skips it when nobody is waiting.
     */
    public function load_participants(): void {
        $this->authors = $this->submitters_with_capability('mod/workshop:submit');
        $this->reviewers = $this->submitters_with_capability('mod/workshop:peerassess');
        if ($this->group_mode() != NOGROUPS) {
            $this->groupsof = $this->group_memberships();
        }
    }

    /**
     * Returns the group mode of the workshop.
     *
     * @return int NOGROUPS, SEPARATEGROUPS or VISIBLEGROUPS.
     */
    public function group_mode(): int {
        return (int) groups_get_activity_groupmode($this->workshop->cm, $this->workshop->course);
    }

    /**
     * Counts the submissions a participant assesses, their own left out.
     *
     * @param int $userid The user id.
     * @return int
     */
    public function assesses(int $userid): int {
        return count($this->assessing[$userid] ?? []);
    }

    /**
     * Counts the reviewers of an author, the author left out.
     *
     * @param int $userid The user id.
     * @return int
     */
    public function reviewers_of(int $userid): int {
        return count($this->assessedby[$userid] ?? []);
    }

    /**
     * Adds an allocation.
     *
     * @param int $reviewerid The reviewer.
     * @param int $authorid The author of the submission.
     */
    public function add(int $reviewerid, int $authorid): void {
        $this->assessing[$reviewerid][$authorid] = true;
        $this->assessedby[$authorid][$reviewerid] = true;
    }

    /**
     * Lists the participants who have submitted and hold a capability.
     *
     * The conditions are those of \workshop::get_users_with_capability(): an active enrolment, membership of the
     * grouping of the workshop when it has one, and its access restrictions. A suspended account is left out too,
     * since nobody can use it to assess.
     *
     * @param string $capability The capability.
     * @return array User ids as keys.
     */
    private function submitters_with_capability(string $capability): array {
        global $DB;

        $enrolled = get_enrolled_with_capabilities_join($this->workshop->context, '', $capability, 0, true);
        if ($enrolled->cannotmatchanyrows) {
            return [];
        }
        $joins = $enrolled->joins;
        $wheres = "$enrolled->wheres AND u.suspended = 0";
        $params = $enrolled->params + ['workshopid' => $this->workshop->id];
        if ($this->workshop->cm->groupingid) {
            $wheres .= ' AND EXISTS (SELECT 1
                                       FROM {groupings_groups} gg
                                       JOIN {groups_members} gm ON gm.groupid = gg.groupid
                                      WHERE gg.groupingid = :groupingid AND gm.userid = u.id)';
            $params['groupingid'] = $this->workshop->cm->groupingid;
        }
        [$restriction, $restrictionparams] = (new \core_availability\info_module($this->workshop->cm))->get_user_list_sql(false);
        if ($restriction) {
            $joins .= " JOIN ($restriction) restricted ON restricted.id = u.id";
            $params += $restrictionparams;
        }
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT u.id
               FROM {user} u
               JOIN {workshop_submissions} ws ON ws.authorid = u.id AND ws.workshopid = :workshopid AND ws.example = 0
                    $joins
              WHERE $wheres",
            $params
        );
        return array_fill_keys($ids, true);
    }

    /**
     * Lists the groups of the course, or of the grouping of the workshop, by member.
     *
     * Hidden groups are included. Core's group functions leave out those the current user may not see, and here
     * the current user is often a participant, so the result would depend on who submits.
     *
     * @return array Group ids by user id.
     */
    private function group_memberships(): array {
        global $DB;

        $params = ['courseid' => $this->workshop->course->id];
        $groupingjoin = '';
        if ($this->workshop->cm->groupingid) {
            $groupingjoin = 'JOIN {groupings_groups} gg ON gg.groupid = g.id AND gg.groupingid = :groupingid';
            $params['groupingid'] = $this->workshop->cm->groupingid;
        }
        $memberships = $DB->get_recordset_sql(
            "SELECT gm.userid, gm.groupid
               FROM {groups_members} gm
               JOIN {groups} g ON g.id = gm.groupid
                    $groupingjoin
              WHERE g.courseid = :courseid",
            $params
        );
        $groupsof = [];
        foreach ($memberships as $membership) {
            $groupsof[$membership->userid][] = (int) $membership->groupid;
        }
        $memberships->close();
        return $groupsof;
    }
}
