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
 * What a participant has to do in a workshop with live allocation.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class participant {
    /** @var string There is nothing to say: no live allocation, no submission, or everything is assessed. */
    public const NOTHING = 'nothing';

    /** @var string The participant should have something to assess, and does not have it yet. */
    public const WAITING = 'waiting';

    /** @var string There is a submission to assess now. */
    public const ASSESS = 'assess';

    /** @var string The example submissions come first. */
    public const EXAMPLES = 'examples';

    /** @var string There is a submission to assess, and the assessment has not opened. */
    public const NOT_OPEN = 'notopen';

    /** @var string The participant is in no group of the workshop, so an allocation can give them nothing. */
    public const OUTSIDE = 'outside';

    /** @var string The assessment deadline has passed. */
    public const CLOSED = 'closed';

    /** @var string One of the constants above. */
    public readonly string $state;

    /** @var array Titles of the submissions still to assess, by assessment id, the oldest allocation first. */
    public readonly array $pending;

    /** @var int How many submissions the participant has to assess and does not have yet, when they can receive them. */
    public readonly int $missing;

    /** @var int When the participant last saved their submission, 0 without a submission. */
    public readonly int $timesaved;

    /**
     * Reads the state of a participant.
     *
     * @param \workshop $workshop The workshop.
     * @param int $userid The user id.
     */
    public function __construct(
        /** @var \workshop The workshop. */
        public readonly \workshop $workshop,
        /** @var int The user id. */
        public readonly int $userid,
    ) {
        global $DB;

        $settings = configuration::form_data($workshop->id);
        $submissions = $DB->get_records(
            'workshop_submissions',
            ['workshopid' => $workshop->id, 'authorid' => $userid, 'example' => 0],
            'id',
            'id, timemodified',
            0,
            1
        );
        $this->timesaved = $submissions ? (int) reset($submissions)->timemodified : 0;

        $pending = [];
        $total = 0;
        if ($submissions) {
            $assessments = $DB->get_records_sql(
                "SELECT a.id, a.grade, s.title
                   FROM {workshop_assessments} a
                   JOIN {workshop_submissions} s ON s.id = a.submissionid
                  WHERE s.workshopid = :workshopid AND s.example = 0
                        AND a.reviewerid = :reviewerid AND s.authorid <> :authorid
               ORDER BY a.id",
                ['workshopid' => $workshop->id, 'reviewerid' => $userid, 'authorid' => $userid]
            );
            $total = count($assessments);
            $pending = array_map(
                fn($row) => $row->title,
                array_filter($assessments, fn($row) => $row->grade === null)
            );
        }
        $this->pending = $pending;
        $live = $settings->enabled && $workshop->latesubmissions && $workshop->phase == \workshop::PHASE_ASSESSMENT;
        $missing = $live && $submissions ? max(0, $this->expected($settings) - $total) : 0;
        $served = !$missing || roster::serves($workshop, $userid);
        $this->missing = $served ? $missing : 0;
        $this->state = $live ? $this->find_state($served) : self::NOTHING;
    }

    /**
     * Returns how many submissions the participant should assess.
     *
     * With the reviews counted per submission there is no such number, only a first one when everybody gets work.
     *
     * @param \stdClass $settings The live allocation settings.
     * @return int
     */
    private function expected(\stdClass $settings): int {
        $number = (int) ($settings->numofreviews ?? 0);
        if (($settings->numper ?? 0) == \workshop_random_allocator_setting::NUMPER_REVIEWER) {
            return $number;
        }
        return $number && $settings->atleastone ? 1 : 0;
    }

    /**
     * Decides the state in a workshop that allocates in this phase.
     *
     * @param bool $served Whether an allocation can give the participant what they do not have.
     * @return string One of the constants of this class.
     */
    private function find_state(bool $served): string {
        if (
            !$this->timesaved
            || !has_capability('mod/workshop:peerassess', $this->workshop->context, $this->userid)
            || ($served && !$this->pending && !$this->missing)
        ) {
            return self::NOTHING;
        }
        $deadline = $this->workshop->assessmentend;
        if ($deadline && $deadline <= \core\di::get(\core\clock::class)->time()) {
            // Somebody with the right to ignore the deadlines may still assess what they have.
            if (!$this->pending || !$this->workshop->assessing_allowed($this->userid)) {
                return self::CLOSED;
            }
        }
        if (!$this->pending && !$served) {
            return is_enrolled($this->workshop->context, $this->userid, '', true) ? self::OUTSIDE : self::NOTHING;
        }
        if (!$this->pending) {
            return self::WAITING;
        }
        // Core names the submissions to assess only to those who are done with the examples.
        [$ready] = $this->workshop->check_examples_assessed_before_assessment($this->userid);
        if (!$ready) {
            return self::EXAMPLES;
        }
        return $this->workshop->assessing_allowed($this->userid) ? self::ASSESS : self::NOT_OPEN;
    }
}
