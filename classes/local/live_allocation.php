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

use workshopallocation_live\task\notify_reviewers;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/workshop/locallib.php');

/**
 * Runs the live allocation of a workshop.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live_allocation {
    /** @var int Seconds during which another run would find the same as the last one, unless somebody submits. */
    private const RECENT = 10;

    /** @var int Seconds by which the clocks of two web nodes may differ. */
    private const CLOCKS = 5;

    /** @var int Seconds after which a lock whose process died is free again, on a site that keeps its locks in a table. */
    private const LOCK_LIFETIME = 10 * MINSECS;

    /**
     * Allocates what is missing in a workshop, and queues the notifications.
     *
     * A run reads the current allocations and then inserts the missing ones, and no unique index protects
     * {workshop_assessments}. Two runs at once would give somebody one submission too many, or the same one
     * twice, so the runs of a workshop take turns, on whatever web node they are:
     *  - the core lock lets a run give up waiting;
     *  - the row of the workshop in {workshopallocation_live}, written first in the transaction, holds back any
     *    other run until this one is committed, even on a site whose locks do not reach every node.
     *
     * @param int $workshopid The workshop instance id.
     * @param int $timeout Seconds to wait for another run to finish.
     * @return bool False when another run held the lock all that time and this one did nothing.
     */
    public static function run(int $workshopid, int $timeout): bool {
        global $DB;

        if (!configuration::is_live($workshopid)) {
            return true;
        }

        $lock = \core\lock\lock_config::get_lock_factory('workshopallocation_live')
            ->get_lock("workshop_$workshopid", $timeout, self::LOCK_LIFETIME);
        if (!$lock) {
            return false;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $now = \core\di::get(\core\clock::class)->time();
            $DB->set_field(configuration::TABLE, 'timeallocated', $now, ['workshopid' => $workshopid]);
            // The phase or the settings may have changed during the wait.
            if (configuration::is_live($workshopid)) {
                self::allocate($workshopid, $now);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if ($transaction->is_disposed()) {
                // The commit itself failed. Core still counts the transaction as open, and the next run of a task
                // that goes on would have none of its own.
                $DB->force_transaction_rollback();
                throw $e;
            }
            $transaction->rollback($e);
        } finally {
            $lock->release();
        }
        return true;
    }

    /**
     * Tells whether the last run is recent and had every submission before it.
     *
     * It spares the page that asks again a run that writes and reads the whole workshop for the same answer. Only the
     * page asks: what this does not see, such as a new member of a group, is for the tasks, which always run.
     *
     * @param int $workshopid The workshop instance id.
     * @return bool
     */
    public static function has_just_run(int $workshopid): bool {
        global $DB;

        $last = (int) $DB->get_field(configuration::TABLE, 'timeallocated', ['workshopid' => $workshopid]);
        if ($last <= \core\di::get(\core\clock::class)->time() - self::RECENT) {
            return false;
        }
        // One from the same second may have arrived after the run read the others, and the time of each comes from the
        // web node it was sent to.
        return !$DB->record_exists_select(
            'workshop_submissions',
            'workshopid = :workshopid AND example = 0 AND timecreated >= :last',
            ['workshopid' => $workshopid, 'last' => $last - self::CLOCKS]
        );
    }

    /**
     * Allocates what is missing. The caller holds the row of the workshop.
     *
     * @param int $workshopid The workshop instance id.
     * @param int $now The time of the run.
     */
    private static function allocate(int $workshopid, int $now): void {
        global $DB;

        $workshop = self::load($workshopid);
        $roster = new roster($workshop);
        $matcher = new matcher(
            $roster,
            configuration::allocator_settings($workshop),
            configuration::gives_everyone_work($workshopid)
        );
        if (!$matcher->is_somebody_waiting()) {
            return;
        }
        $roster->load_participants();
        $pairs = $matcher->match();
        $there = self::hold_submissions(array_map(fn($pair) => $roster->submissions[$pair[1]], $pairs));
        $pairs = array_filter($pairs, fn($pair) => isset($there[$roster->submissions[$pair[1]]]));
        if (!$pairs) {
            return;
        }

        // The same values as \workshop::add_allocation(), which takes two queries for each allocation.
        $common = [
            'weight' => 1,
            'timecreated' => $now,
            'feedbackauthorformat' => editors_get_preferred_format(),
            'feedbackreviewerformat' => editors_get_preferred_format(),
        ];
        $rows = [];
        foreach ($pairs as [$reviewerid, $authorid]) {
            $rows[] = ['submissionid' => $roster->submissions[$authorid], 'reviewerid' => $reviewerid] + $common;
        }
        $DB->insert_records('workshop_assessments', $rows);
        // A self-assessment is no news.
        $received = array_filter($pairs, fn($pair) => $pair[0] !== $pair[1]);
        notify_reviewers::queue($workshopid, array_column($received, 0));
    }

    /**
     * Holds submissions until the end of the transaction, and tells which of them still exist.
     *
     * Core deletes the assessments of a submission and then the submission, with no lock. One deleted since it was read
     * is left out here. One that is being deleted now waits for the commit, and {@see \workshopallocation_live\observer}
     * then deletes what this run gave of it.
     *
     * @param array $ids Submission ids, with repetitions.
     * @return array The ids of those that exist, as keys.
     */
    private static function hold_submissions(array $ids): array {
        global $DB;

        $ids = array_unique($ids);
        // Always in the same order, so that two transactions cannot wait for each other.
        sort($ids);
        $there = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->execute("UPDATE {workshop_submissions} SET authorid = authorid WHERE id $insql", $params);
            $there += array_fill_keys($DB->get_fieldset_select('workshop_submissions', 'id', "id $insql", $params), true);
        }
        return $there;
    }

    /**
     * Loads a workshop.
     *
     * @param int $workshopid The workshop instance id.
     * @return \workshop
     */
    public static function load(int $workshopid): \workshop {
        global $DB;

        $record = $DB->get_record('workshop', ['id' => $workshopid], '*', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($record, 'workshop');
        return new \workshop($record, $cm, $course);
    }
}
