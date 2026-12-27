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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\local\configuration;
use workshopallocation_live\task\allocate;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once(__DIR__ . '/fixtures/live_workshop.php');

/**
 * Tests what starts an allocation.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(observer::class)]
#[CoversClass(allocate::class)]
#[CoversClass(configuration::class)]
final class observer_test extends \advanced_testcase {
    use live_workshop;

    /** @var array The submissions a late assessment was written for. */
    private static array $late = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The observers wait for the end of the transaction, which PHPUnit would keep open.
        $this->preventResetByRollback();
    }

    /**
     * Lists the workshops of the queued allocations.
     *
     * @return array Workshop ids.
     */
    private function queued(): array {
        $tasks = \core\task\manager::get_adhoc_tasks(allocate::class);
        return array_values(array_map(fn($task) => (int) $task->get_custom_data()->workshopid, $tasks));
    }

    /**
     * A submission queues one allocation for its workshop, and its author waits for nothing.
     */
    public function test_submission_queues_one_allocation(): void {
        $workshop = $this->create_live_workshop();
        $this->create_live_workshop();
        foreach ($this->create_students($workshop, 3) as $student) {
            $this->submit($workshop, $student);
        }
        $this->assertSame([(int) $workshop->id], $this->queued());
        $this->assertSame([], $this->allocations($workshop));

        $this->run_allocations();
        $this->assertCount(3, $this->allocations($workshop));
        $this->assertSame([], $this->queued());
    }

    /**
     * Nothing is queued for a workshop that does not allocate now.
     *
     * @param array $settings Fields of the live allocation form.
     * @param int $phase The phase.
     */
    #[DataProvider('inactive_provider')]
    public function test_inactive_workshop_queues_nothing(array $settings, int $phase): void {
        $workshop = $this->create_live_workshop([], $settings);
        $workshop->switch_phase($phase);
        $this->submit($workshop, $this->create_students($workshop, 1)[0]);
        $this->assertSame([], $this->queued());
    }

    /**
     * Data for {@see self::test_inactive_workshop_queues_nothing()}.
     *
     * @return array
     */
    public static function inactive_provider(): array {
        return [
            'disabled' => [['enabled' => 0], 30],
            'submission phase' => [[], 20],
        ];
    }

    /**
     * Submissions made earlier are allocated when the assessment phase starts, by hand or at the deadline.
     *
     * @param bool $automatic Whether the deadline switches the phase.
     */
    #[DataProvider('switch_provider')]
    public function test_start_of_the_assessment_phase(bool $automatic): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $workshop->switch_phase(\workshop::PHASE_SUBMISSION);
        $students = $this->create_students($workshop, 2);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->assertSame([], $this->queued());

        if ($automatic) {
            $DB->update_record('workshop', (object) [
                'id' => $workshop->id,
                'phaseswitchassessment' => 1,
                'submissionend' => time() - 60,
            ]);
            ob_start();
            (new \mod_workshop\task\cron_task())->execute();
            ob_end_clean();
        } else {
            $workshop->switch_phase(\workshop::PHASE_ASSESSMENT);
        }
        $this->assertEquals(\workshop::PHASE_ASSESSMENT, $DB->get_field('workshop', 'phase', ['id' => $workshop->id]));
        $this->run_allocations();
        $this->assertSame($this->everyone_reviews_everyone($students), $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_start_of_the_assessment_phase()}.
     *
     * @return array
     */
    public static function switch_provider(): array {
        return [
            'by hand' => [false],
            'at the deadline' => [true],
        ];
    }

    /**
     * Those who lose their work with a deleted submission receive another one.
     */
    public function test_deleted_submission(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, $students);
        [$assesses] = $this->loads($workshop, $students);
        $this->assertSame([1, 1, 1], $assesses);

        [$deleted, $one, $two] = $students;
        $this->setAdminUser();
        $workshop->delete_submission($DB->get_record('workshop_submissions', ['authorid' => $deleted->id]));
        $this->run_allocations();
        $between = array_intersect($this->everyone_reviews_everyone([$one, $two]), $this->allocations($workshop));
        $this->assertSame($this->everyone_reviews_everyone([$one, $two]), array_values($between));
    }

    /**
     * Enabling the method allocates what is already there.
     */
    public function test_saving_the_settings(): void {
        $workshop = $this->create_live_workshop([], ['enabled' => 0]);
        $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $students);
        $this->assertSame([], $this->allocations($workshop));

        configuration::save($workshop->id, (object) ['enabled' => 1, 'numofreviews' => 1, 'numper' => 2]);
        $this->run_allocations();
        $this->assertSame($this->everyone_reviews_everyone($students), $this->allocations($workshop));
    }

    /**
     * The task is queued once the transaction that saves the submission is committed.
     */
    public function test_task_waits_for_the_transaction(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $transaction = $DB->start_delegated_transaction();
        $this->submit($workshop, $this->create_students($workshop, 1)[0]);
        $this->assertSame([], $this->queued());
        $transaction->allow_commit();
        $this->assertSame([(int) $workshop->id], $this->queued());
    }

    /**
     * What an allocation gave of a submission while it was being deleted goes with it.
     */
    public function test_nothing_is_left_of_a_deleted_submission(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        $id = $this->submit($workshop, $one);
        $kept = $this->submit($workshop, $two);
        $this->run_allocations();
        $this->assertTrue($DB->record_exists('workshop_assessments', ['submissionid' => $kept]));

        // Core has deleted the assessments and then the submission. This one was written in between.
        $observers = [[
            'eventname' => '\mod_workshop\event\submission_deleted',
            'callback' => '\workshopallocation_live\observer_test::write_a_late_assessment',
            'priority' => 100,
            'internal' => false,
        ], [
            'eventname' => '\mod_workshop\event\submission_deleted',
            'callback' => '\workshopallocation_live\observer::submission_deleted',
            'internal' => false,
        ]];
        \core\event\manager::phpunit_replace_observers($observers);
        $workshop->delete_submission($workshop->get_submission_by_id($id));
        $this->assertSame([$id], self::$late);
        $this->assertFalse($DB->record_exists('workshop_assessments', ['submissionid' => $id]));
        $this->assertTrue($DB->record_exists('workshop_assessments', ['submissionid' => $kept]));
    }

    /**
     * Writes an assessment of a submission that has just been deleted, as an allocation of another process may.
     *
     * @param \mod_workshop\event\submission_deleted $event The event.
     */
    public static function write_a_late_assessment(\mod_workshop\event\submission_deleted $event): void {
        global $DB;

        $DB->insert_record('workshop_assessments', (object) [
            'submissionid' => $event->objectid, 'reviewerid' => $event->relateduserid, 'weight' => 1, 'timecreated' => time(),
        ]);
        self::$late[] = (int) $event->objectid;
    }
}
