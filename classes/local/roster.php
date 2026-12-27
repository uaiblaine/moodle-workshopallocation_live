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
    /** @var int After how many people with the same answer the activity counts as open, or closed, to the rest. */
    private const SAMPLE = 20;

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
     *      reviewers who may no longer assess and had not done it: nobody would ever assess that submission.
     */
    public array $assessedby = [];

    /** @var array Authors who already have a self-assessment, as keys. */
    public array $selfassessing = [];

    /** @var array|null Group ids by user id, null when the workshop does not use groups. */
    public ?array $groupsof = null;

    /** @var array Whether each person asked about can open the activity now, by user id. */
    private array $opens = [];

    /** @var bool|null Whether an access restriction may keep somebody out now, null until it is asked. */
    private ?bool $restricted = null;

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
     * Lists the allocations of people who may no longer assess: they left the course or the grouping of the activity,
     * lost the right to assess, or their account is suspended.
     *
     * What they already assessed stays.
     *
     * @return array Author ids as keys, by reviewer id.
     */
    private function reviewers_who_left(): array {
        global $DB;

        $where = '';
        $params = ['reviewedid' => $this->workshop->id];
        $able = self::taking_part($this->workshop, 'mod/workshop:peerassess');
        if ($able) {
            // Not a join: PostgreSQL then guesses few people, and compares each reviewer with the whole class.
            $where = "AND a.reviewerid NOT IN (SELECT u.id FROM {user} u $able->joins WHERE $able->wheres)";
            $params += $able->params;
        }
        $records = $DB->get_recordset_sql(
            "SELECT a.reviewerid, s.authorid
               FROM {workshop_submissions} s
               JOIN {workshop_assessments} a ON a.submissionid = s.id
              WHERE s.workshopid = :reviewedid AND s.example = 0 AND a.grade IS NULL $where",
            $params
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
     * @param string $capability The capability.
     * @return array User ids as keys.
     */
    private function submitters_with_capability(string $capability): array {
        global $DB;

        $able = self::taking_part($this->workshop, $capability);
        if (!$able) {
            return [];
        }
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT u.id
               FROM {user} u
               JOIN {workshop_submissions} ws ON ws.authorid = u.id AND ws.workshopid = :submittedid AND ws.example = 0
                    $able->joins
              WHERE $able->wheres",
            $able->params + ['submittedid' => $this->workshop->id]
        );
        return array_fill_keys($ids, true);
    }

    /**
     * Builds the condition for a person to take part in a workshop with a capability.
     *
     * It is that of \workshop::get_users_with_capability(): an active enrolment, membership of the grouping of the
     * workshop when it has one, and its access restrictions. A suspended account is left out too, since nobody can use
     * it to assess.
     *
     * @param \workshop $workshop The workshop.
     * @param string $capability The capability.
     * @return \core\dml\sql_join|null Joins and conditions on {user} u, null when nobody can.
     */
    private static function taking_part(\workshop $workshop, string $capability): ?\core\dml\sql_join {
        $enrolled = get_enrolled_with_capabilities_join($workshop->context, '', $capability, 0, true);
        if ($enrolled->cannotmatchanyrows) {
            return null;
        }
        $joins = $enrolled->joins;
        $wheres = "$enrolled->wheres AND u.suspended = 0";
        $params = $enrolled->params;
        if ($workshop->cm->groupingid) {
            $wheres .= ' AND EXISTS (SELECT 1
                                       FROM {groupings_groups} gg
                                       JOIN {groups_members} gm ON gm.groupid = gg.groupid
                                      WHERE gg.groupingid = :groupingid AND gm.userid = u.id)';
            $params['groupingid'] = $workshop->cm->groupingid;
        }
        [$restriction, $restrictionparams] = (new \core_availability\info_module($workshop->cm))->get_user_list_sql(false);
        if ($restriction) {
            $joins .= " JOIN ($restriction) restricted ON restricted.id = u.id";
            $params += $restrictionparams;
        }
        return new \core\dml\sql_join($joins, $wheres, $params);
    }

    /**
     * Tells whether an allocation can give something to a participant who submitted.
     *
     * In a workshop with groups, somebody in none of them is paired with nobody.
     *
     * @param \workshop $workshop The workshop.
     * @param int $userid The user id.
     * @return bool
     */
    public static function serves(\workshop $workshop, int $userid): bool {
        global $DB;

        $able = self::taking_part($workshop, 'mod/workshop:peerassess');
        if (
            !$able || !$DB->record_exists_sql(
                "SELECT u.id FROM {user} u $able->joins WHERE $able->wheres AND u.id = :servedid",
                $able->params + ['servedid' => $userid]
            )
        ) {
            return false;
        }
        // Whoever is in a group of the grouping is in a group.
        return $workshop->cm->groupingid
            || groups_get_activity_groupmode($workshop->cm, $workshop->course) == NOGROUPS
            || $DB->record_exists_sql(
                "SELECT gm.id
                   FROM {groups_members} gm
                   JOIN {groups} g ON g.id = gm.groupid
                  WHERE g.courseid = :courseid AND gm.userid = :userid",
                ['courseid' => $workshop->course->id, 'userid' => $userid]
            );
    }

    /**
     * Tells whether a reviewer can open the activity now, as the notification asks before it is sent.
     *
     * The lists above know the restrictions about groups and profiles. The others, such as a date or a completed
     * activity, are asked for each person, which takes several queries. Everybody here could open the activity once, to
     * submit, and what has changed since is most often the same for all. So when a number of people get one answer, the
     * rest of a large class is not asked.
     *
     * @param int $userid The user id.
     * @return bool
     */
    public function can_open(int $userid): bool {
        $this->restricted ??= $this->is_restricted();
        if (!$this->restricted) {
            return true;
        }
        if (!isset($this->opens[$userid])) {
            if (count($this->opens) >= self::SAMPLE && count(array_unique($this->opens)) === 1) {
                return reset($this->opens);
            }
            $this->opens[$userid] = \core_availability\info_module::is_user_visible($this->workshop->cm, $userid, false);
        }
        return $this->opens[$userid];
    }

    /**
     * Tells whether an access restriction of the activity, or of a section it is in, may keep somebody out now.
     *
     * A date that has not passed keeps nobody out, and core says so without asking about anybody. A hidden section hides
     * its activities, and {@see configuration::is_live()} leaves those out.
     *
     * @return bool
     */
    private function is_restricted(): bool {
        if (!(new \core_availability\info_module($this->workshop->cm))->is_available_for_all()) {
            return true;
        }
        $section = $this->workshop->cm->get_section_info();
        while ($section) {
            if (!(new \core_availability\info_section($section))->is_available_for_all()) {
                return true;
            }
            $section = $section->get_component_instance()?->get_parent_section();
        }
        return false;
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
