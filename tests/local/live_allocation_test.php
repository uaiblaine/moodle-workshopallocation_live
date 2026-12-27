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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\fixtures\scripted_condition;
use workshopallocation_live\fixtures\test_lock_factory;
use workshopallocation_live\task\allocate;
use workshopallocation_live\task\notify_reviewers;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once(__DIR__ . '/../fixtures/live_workshop.php');
require_once(__DIR__ . '/../fixtures/scripted_condition.php');
require_once(__DIR__ . '/../fixtures/test_lock_factory.php');

/**
 * Tests who assesses whom after an allocation, and how allocations of one workshop take turns.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(live_allocation::class)]
#[CoversClass(matcher::class)]
#[CoversClass(pool::class)]
#[CoversClass(roster::class)]
#[CoversClass(configuration::class)]
final class live_allocation_test extends \advanced_testcase {
    use live_workshop;

    /** @var array Settings that count the reviews per submission. */
    private const PER_SUBMISSION = ['numper' => \workshop_random_allocator_setting::NUMPER_SUBMISSION];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The observers wait for the end of the transaction, which PHPUnit would keep open.
        $this->preventResetByRollback();
    }

    #[\Override]
    protected function tearDown(): void {
        test_lock_factory::$answer = null;
        test_lock_factory::$held = [];
        parent::tearDown();
    }

    /**
     * Hands the plugin's locks to a test.
     *
     * @param \Closure $answer Receives the resource and the timeout; false refuses the lock.
     */
    private function control_locks(\Closure $answer): void {
        global $CFG;

        $CFG->lock_factory = '\\' . test_lock_factory::class;
        test_lock_factory::$answer = $answer;
    }

    /**
     * Counting per reviewer, everybody who submits gets exactly the number of reviews, on arrival.
     */
    public function test_one_review_per_reviewer(): void {
        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 5);

        $this->submit_in_turn($workshop, [$students[0]]);
        $this->assertSame([], $this->allocations($workshop));

        foreach ([1, 2, 3, 4] as $last) {
            $this->submit_in_turn($workshop, [$students[$last]]);
            [$assesses] = $this->loads($workshop, $students);
            $this->assertSame(array_pad(array_fill(0, $last + 1, 1), 5, 0), $assesses);
        }
        // Those who have fewest reviewers come first: nobody but the last one is left without.
        [, $assessedby] = $this->loads($workshop, $students);
        $this->assertSame(1, count(array_filter($assessedby, fn($number) => !$number)));
        $this->assertSame(0, $assessedby[4]);
    }

    /**
     * Somebody who asked for more reviews than there are submissions gets the rest as others arrive.
     */
    public function test_waiting_participants_receive_the_rest_later(): void {
        $workshop = $this->create_live_workshop([], ['numofreviews' => 3]);
        $students = $this->create_students($workshop, 4);
        foreach ([1, 2, 3, 4] as $number) {
            $this->submit_in_turn($workshop, [$students[$number - 1]]);
            $expected = $this->everyone_reviews_everyone(array_slice($students, 0, $number));
            $this->assertSame($expected, $this->allocations($workshop));
        }
    }

    /**
     * Somebody who already has part of their reviews gets only the rest, however many submissions there are.
     */
    public function test_only_the_missing_reviews_are_given(): void {
        $workshop = $this->create_live_workshop([], ['numofreviews' => 2]);
        $students = $this->create_students($workshop, 8);
        $this->submit_in_turn($workshop, array_slice($students, 0, 2));
        [$assesses] = $this->loads($workshop, $students);
        $this->assertSame([1, 1, 0, 0, 0, 0, 0, 0], $assesses);

        foreach (array_slice($students, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        [$assesses] = $this->loads($workshop, $students);
        $this->assertSame(array_fill(0, 8, 2), $assesses);
    }

    /**
     * Counting per submission, everybody still gets something to assess when the option is on.
     *
     * @param bool $atleastone The option.
     * @param int $idle How many participants have nothing to assess after five submissions.
     */
    #[DataProvider('at_least_one_provider')]
    public function test_one_review_per_submission(bool $atleastone, int $idle): void {
        $workshop = $this->create_live_workshop([], self::PER_SUBMISSION + ['atleastone' => $atleastone]);
        $students = $this->create_students($workshop, 5);
        $this->submit_in_turn($workshop, $students);

        [$assesses, $assessedby] = $this->loads($workshop, $students);
        $this->assertSame($idle, count(array_filter($assesses, fn($number) => !$number)));
        $this->assertGreaterThanOrEqual(1, min($assessedby));
        if (!$atleastone) {
            $this->assertSame([1, 1, 1, 1, 1], $assessedby);
        }
    }

    /**
     * Data for {@see self::test_one_review_per_submission()}.
     *
     * @return array
     */
    public static function at_least_one_provider(): array {
        return [
            'on' => [true, 0],
            'off' => [false, 1],
        ];
    }

    /**
     * A workshop set up with the original plugin leaves nobody without work either.
     */
    public function test_settings_of_the_original_plugin(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $settings = ['numofreviews' => 1, 'numper' => 1, 'excludesamegroup' => false, 'addselfassessment' => false];
        $DB->set_field(configuration::TABLE, 'settings', json_encode($settings), ['workshopid' => $workshop->id]);
        $students = $this->create_students($workshop, 5);
        $this->submit_in_turn($workshop, $students);
        [$assesses, $assessedby] = $this->loads($workshop, $students);
        $this->assertGreaterThanOrEqual(1, min($assesses));
        $this->assertGreaterThanOrEqual(1, min($assessedby));

        // The option can still be turned off.
        configuration::save($workshop->id, (object) ($settings + ['enabled' => 1, 'atleastone' => 0]));
        $this->assertFalse(configuration::gives_everyone_work($workshop->id));
    }

    /**
     * Somebody who left before assessing does not count as a reviewer, and what others assessed stays.
     *
     * @param string $table Where the person is suspended.
     * @param string $field The column that names the person.
     * @param array $values The change.
     */
    #[DataProvider('left_provider')]
    public function test_reviewers_who_left_are_replaced(string $table, string $field, array $values): void {
        global $DB;

        $workshop = $this->create_live_workshop([], self::PER_SUBMISSION);
        [$pending, $assessed, $gone, $busy, $new] = $this->create_students($workshop, 5);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        foreach ([$pending, $assessed, $gone, $busy] as $student) {
            $submissions[$student->id] = $this->submit($workshop, $student);
        }
        $generator->create_assessment($submissions[$pending->id], $gone->id);
        $generator->create_assessment($submissions[$assessed->id], $gone->id, ['grade' => 80]);
        $generator->create_assessment($submissions[$busy->id], $pending->id);
        foreach ($values as $column => $value) {
            $DB->set_field($table, $column, $value, [$field => $gone->id]);
        }

        $this->submit_in_turn($workshop, [$new]);
        $reviewers = fn($author) => array_column(
            array_filter($workshop->get_allocations(), fn($row) => $row->authorid == $author->id),
            'reviewerid'
        );
        $this->assertCount(2, $reviewers($pending));
        $this->assertEquals([$gone->id], $reviewers($assessed));
        $this->assertCount(1, $reviewers($busy));
        $this->assertSame([], $reviewers($gone));
    }

    /**
     * Data for {@see self::test_reviewers_who_left_are_replaced()}.
     *
     * @return array
     */
    public static function left_provider(): array {
        return [
            'suspended in the course' => ['user_enrolments', 'userid', ['status' => ENROL_USER_SUSPENDED]],
            'enrolment ended' => ['user_enrolments', 'userid', ['timeend' => 1000]],
            'suspended account' => ['user', 'id', ['suspended' => 1]],
        ];
    }

    /**
     * Somebody who may no longer take part does not count as a reviewer, and does again when they may.
     *
     * @param bool $bygrouping Whether the person leaves the grouping of the activity, or loses the right to assess.
     */
    #[DataProvider('may_not_assess_provider')]
    public function test_reviewers_who_may_not_assess_are_replaced(bool $bygrouping): void {
        global $DB;

        $workshop = $this->create_live_workshop([], self::PER_SUBMISSION + ['atleastone' => 0]);
        [$author, $gone, $new] = $students = $this->create_students($workshop, 3);
        $groupid = $this->create_group($workshop, $students);
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $workshop->course->id]);
        groups_assign_grouping($grouping->id, $groupid);
        $DB->set_field('course_modules', 'groupingid', $grouping->id, ['id' => $workshop->cm->id]);
        rebuild_course_cache($workshop->course->id, true);
        $this->submit_in_turn($workshop, [$author, $gone]);
        $reviewers = fn(): array => array_column(
            array_filter($workshop->get_allocations(), fn($row) => $row->authorid == $author->id),
            'reviewerid'
        );
        $this->assertEquals([$gone->id], $reviewers());

        if ($bygrouping) {
            groups_remove_member($groupid, $gone->id);
        } else {
            $this->prohibit($workshop, $gone, 'mod/workshop:peerassess');
        }
        $this->submit_in_turn($workshop, [$new]);
        $this->assertEqualsCanonicalizing([$gone->id, $new->id], $reviewers());
    }

    /**
     * Data for {@see self::test_reviewers_who_may_not_assess_are_replaced()}.
     *
     * @return array
     */
    public static function may_not_assess_provider(): array {
        return [
            'left the grouping' => [true],
            'lost the right to assess' => [false],
        ];
    }

    /**
     * Nobody receives what they cannot open now, and the others are served meanwhile.
     *
     * @param int $numper How the reviews are counted.
     */
    #[DataProvider('numper_provider')]
    public function test_nothing_is_given_to_who_cannot_open_it(int $numper): void {
        $workshop = $this->create_live_workshop(
            ['useselfassessment' => 1],
            ['numper' => $numper, 'atleastone' => 1, 'addselfassessment' => 1]
        );
        [$out, $one, $two] = $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $open = false;
        scripted_condition::restrict($workshop, function (int $userid) use ($out, &$open): bool {
            return $open || $userid != $out->id;
        });
        $this->run_allocations();
        [$assesses] = $this->loads($workshop, $students);
        $this->assertSame(0, $assesses[0]);
        $this->assertGreaterThanOrEqual(2, min($assesses[1], $assesses[2]));
        $this->assertCount(2, array_unique(array_merge(...array_map(
            fn($task) => $task->get_custom_data()->reviewerids,
            array_values(\core\task\manager::get_adhoc_tasks(notify_reviewers::class))
        ))));

        $open = true;
        get_fast_modinfo($workshop->course->id, 0, true);
        live_allocation::run($workshop->id, 0);
        $this->assertGreaterThanOrEqual(2, $this->loads($workshop, $students)[0][0]);
    }

    /**
     * A date that has not come keeps nobody out, and then nothing is asked for each person.
     */
    public function test_an_open_date_costs_nothing(): void {
        global $DB;

        $reads = [];
        foreach ([4, 40] as $size) {
            $workshop = $this->create_live_workshop();
            $until = \availability_date\condition::get_json(\availability_date\condition::DIRECTION_UNTIL, time() + DAYSECS);
            $availability = json_encode(\core_availability\tree::get_root_json([$until]));
            $DB->set_field('course_modules', 'availability', $availability, ['id' => $workshop->cm->id]);
            rebuild_course_cache($workshop->course->id, true);
            foreach ($this->create_students($workshop, $size) as $student) {
                $this->submit($workshop, $student);
            }
            $before = $DB->perf_get_reads();
            live_allocation::run($workshop->id, 0);
            $reads[] = $DB->perf_get_reads() - $before;
            $this->assertCount($size, $this->allocations($workshop));
        }
        // A person takes several queries, and one or two of a run depend on what the test had cached.
        $this->assertLessThan($reads[0] + 10, $reads[1]);
    }

    /**
     * The restrictions of the section, or of the one above a subsection, close the activity as its own do.
     *
     * @param bool $above Whether the activity is in a subsection of the restricted section.
     */
    #[DataProvider('section_provider')]
    public function test_a_closed_section_counts(bool $above): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $restricted = (int) $workshop->cm->section;
        if ($above) {
            $courseid = $workshop->course->id;
            $this->getDataGenerator()->create_module('subsection', ['course' => $courseid, 'section' => 0]);
            $conditions = ['course' => $courseid, 'component' => 'mod_subsection'];
            $section = $DB->get_record('course_sections', $conditions, '*', MUST_EXIST);
            \core_courseformat\formatactions::cm($courseid)->move_end_section($workshop->cm->id, $section->id);
            $workshop = $this->load_workshop($workshop->id);
            $this->assertNotEquals($restricted, $workshop->cm->section);
        }
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $open = false;
        scripted_condition::restrict($workshop, function () use (&$open): bool {
            return $open;
        }, $restricted);
        live_allocation::run($workshop->id, 0);
        $this->assertSame([], $this->allocations($workshop));
        $open = true;
        get_fast_modinfo($workshop->course->id, 0, true);
        live_allocation::run($workshop->id, 0);
        $this->assertCount(2, $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_a_closed_section_counts()}.
     *
     * @return array
     */
    public static function section_provider(): array {
        return [
            'its own section' => [false],
            'the section above' => [true],
        ];
    }

    /**
     * When a class gets one answer, not everybody is asked about.
     *
     * @param int $numper How the reviews are counted.
     * @param bool $open Whether they can all open the activity, or none of them.
     */
    #[DataProvider('one_answer_provider')]
    public function test_a_class_with_one_answer_costs_little(int $numper, bool $open): void {
        $workshop = $this->create_live_workshop([], ['numper' => $numper]);
        foreach ($this->create_students($workshop, 30) as $student) {
            $this->submit($workshop, $student);
        }
        $asked = [];
        scripted_condition::restrict($workshop, function (int $userid) use (&$asked, $open): bool {
            $asked[$userid] = true;
            return $open;
        });
        live_allocation::run($workshop->id, 0);
        $this->assertCount($open ? 30 : 0, $this->allocations($workshop));
        $this->assertGreaterThan(0, count($asked));
        $this->assertLessThanOrEqual(20, count($asked));
    }

    /**
     * Data for {@see self::test_a_class_with_one_answer_costs_little()}.
     *
     * @return array
     */
    public static function one_answer_provider(): array {
        return [
            'per submission, open' => [1, true],
            'per submission, closed' => [1, false],
            'per reviewer, open' => [2, true],
            'per reviewer, closed' => [2, false],
        ];
    }

    /**
     * When some can open the activity and some cannot, each person is asked about.
     */
    public function test_a_class_with_two_answers_is_asked_one_by_one(): void {
        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 30);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        scripted_condition::restrict($workshop, fn(int $userid): bool => $userid % 2 === 0);
        live_allocation::run($workshop->id, 0);
        [$assesses] = $this->loads($workshop, $students);
        $this->assertSame(array_map(fn($student) => $student->id % 2 === 0 ? 1 : 0, $students), $assesses);
    }

    /**
     * A submission deleted while an allocation runs is given to nobody.
     */
    public function test_a_submission_deleted_meanwhile_is_not_allocated(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$deleted, $one, $two] = $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $ids[$student->id] = $this->submit($workshop, $student);
        }
        // The restriction is asked after the submissions were read and before the allocations are written.
        scripted_condition::restrict($workshop, function () use ($ids, $deleted, $DB): bool {
            $DB->delete_records('workshop_submissions', ['id' => $ids[$deleted->id]]);
            return true;
        });
        live_allocation::run($workshop->id, 0);
        $this->assertFalse($DB->record_exists('workshop_submissions', ['id' => $ids[$deleted->id]]));
        $this->assertFalse($DB->record_exists('workshop_assessments', ['submissionid' => $ids[$deleted->id]]));
        $this->assertGreaterThan(0, $DB->count_records('workshop_assessments'));
    }

    /**
     * A whole class allocated at once is shared evenly.
     *
     * @param int $numper How the reviews are counted.
     */
    #[DataProvider('numper_provider')]
    public function test_whole_class_at_once(int $numper): void {
        $workshop = $this->create_live_workshop([], ['numper' => $numper, 'numofreviews' => 3]);
        $students = $this->create_students($workshop, 30);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->assertSame([], $this->allocations($workshop));
        $this->run_allocations();

        $allocations = $this->allocations($workshop);
        $this->assertCount(90, $allocations);
        $this->assertCount(90, array_unique($allocations));
        $this->assertSame([], preg_grep('/^(\d+) > \1$/', $allocations));
        [$assesses, $assessedby] = $this->loads($workshop, $students);
        [$exact, $shared] = $numper === \workshop_random_allocator_setting::NUMPER_REVIEWER
            ? [$assesses, $assessedby]
            : [$assessedby, $assesses];
        $this->assertSame(array_fill(0, 30, 3), $exact);
        $this->assertLessThanOrEqual(5, max($shared));
        $this->assertGreaterThanOrEqual(1, min($shared));
    }

    /**
     * Data for tests that apply to both ways of counting.
     *
     * @return array
     */
    public static function numper_provider(): array {
        return [
            'per submission' => [1],
            'per reviewer' => [2],
        ];
    }

    /**
     * Zero reviews allocate nothing, whatever the other options.
     */
    public function test_zero_reviews(): void {
        $workshop = $this->create_live_workshop([], self::PER_SUBMISSION + ['numofreviews' => 0, 'atleastone' => 1]);
        $this->submit_in_turn($workshop, $this->create_students($workshop, 3));
        $this->assertSame([], $this->allocations($workshop));
    }

    /**
     * Nothing is allocated unless the method is enabled, in the assessment phase and before its deadline.
     *
     * @param array $settings Fields of the live allocation form.
     * @param int $phase The phase.
     * @param int $deadline Seconds from now to the assessment deadline, 0 for none.
     * @param int $expected The number of allocations after two submissions.
     */
    #[DataProvider('conditions_provider')]
    public function test_conditions(array $settings, int $phase, int $deadline, int $expected): void {
        global $DB;

        $workshop = $this->create_live_workshop([], $settings);
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $DB->set_field('workshop', 'phase', $phase, ['id' => $workshop->id]);
        $DB->set_field('workshop', 'assessmentend', $deadline ? time() + $deadline : 0, ['id' => $workshop->id]);
        $this->assertTrue(live_allocation::run($workshop->id, 0));
        $this->assertCount($expected, $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_conditions()}.
     *
     * @return array
     */
    public static function conditions_provider(): array {
        return [
            'enabled, assessment phase' => [[], 30, 0, 2],
            'before the deadline' => [[], 30, 3600, 2],
            'after the deadline' => [[], 30, -3600, 0],
            'disabled' => [['enabled' => 0], 30, 0, 0],
            'submission phase' => [[], 20, 0, 0],
            'evaluation phase' => [[], 40, 0, 0],
        ];
    }

    /**
     * Nothing is allocated where nobody could open it, and the scheduled task finds it once it is shown.
     *
     * @param string $table The table of the record to hide.
     * @param string $field The field.
     */
    #[DataProvider('hidden_provider')]
    public function test_nothing_is_allocated_out_of_sight(string $table, string $field): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $id = ['course' => $workshop->course->id, 'course_modules' => $workshop->cm->id, 'workshop' => $workshop->id][$table];
        $DB->set_field($table, $field, 0, ['id' => $id]);
        $this->assertTrue(live_allocation::run($workshop->id, 0));
        $this->assertSame([], $this->allocations($workshop));
        $this->assertSame([], configuration::live_workshops());

        $DB->set_field($table, $field, 1, ['id' => $id]);
        $this->assertEquals([$workshop->id], configuration::live_workshops());
        $this->assertTrue(live_allocation::run($workshop->id, 0));
        $this->assertCount(2, $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_nothing_is_allocated_out_of_sight()}.
     *
     * @return array
     */
    public static function hidden_provider(): array {
        return [
            'hidden course' => ['course', 'visible'],
            'hidden activity' => ['course_modules', 'visible'],
            'late submissions turned off' => ['workshop', 'latesubmissions'],
        ];
    }

    /**
     * People who can no longer take part neither receive submissions nor have theirs assessed.
     */
    public function test_people_who_left_are_not_allocated(): void {
        global $DB;

        $workshop = $this->create_live_workshop([], ['numofreviews' => 5]);
        [$suspended, $restricted, $one, $two] = $students = $this->create_students($workshop, 4);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $suspended->id]);
        $group = $this->create_group($workshop, [$suspended, $one, $two]);
        $availability = json_encode(\core_availability\tree::get_root_json([
            \availability_group\condition::get_json($group),
        ]));
        $DB->set_field('course_modules', 'availability', $availability, ['id' => $workshop->cm->id]);
        rebuild_course_cache($workshop->course->id, true);

        $this->run_allocations();
        $this->assertSame($this->everyone_reviews_everyone([$one, $two]), $this->allocations($workshop));

        // Both come back, and the next allocation finds them.
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $suspended->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group, 'userid' => $restricted->id]);
        live_allocation::run($workshop->id, 0);
        $this->assertSame($this->everyone_reviews_everyone($students), $this->allocations($workshop));
    }

    /**
     * A participant without one of the two rights takes part with the other one only.
     *
     * @param int $numper How the reviews are counted.
     */
    #[DataProvider('numper_provider')]
    public function test_rights_to_submit_and_to_assess(int $numper): void {
        $workshop = $this->create_live_workshop([], ['numper' => $numper, 'numofreviews' => 5]);
        [$noassess, $nosubmit, $both] = $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->prohibit($workshop, $noassess, 'mod/workshop:peerassess');
        $this->prohibit($workshop, $nosubmit, 'mod/workshop:submit');
        $this->run_allocations();

        $expected = ["$nosubmit->id > $noassess->id", "$nosubmit->id > $both->id", "$both->id > $noassess->id"];
        sort($expected);
        $this->assertSame($expected, $this->allocations($workshop));
    }

    /**
     * With separate groups, pairs share a group, and a group with nobody to pair does not stop the others.
     *
     * @param int $numper How the reviews are counted.
     */
    #[DataProvider('numper_provider')]
    public function test_separate_groups(int $numper): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS], ['numper' => $numper, 'numofreviews' => 5]);
        [$alone, $one, $two, $three, $nogroup] = $students = $this->create_students($workshop, 5);
        $this->create_group($workshop, [$alone]);
        $this->create_group($workshop, [$one, $two]);
        $this->create_group($workshop, [$two, $three]);
        $this->submit_in_turn($workshop, $students);

        $expected = [
            ...$this->everyone_reviews_everyone([$one, $two]),
            ...$this->everyone_reviews_everyone([$two, $three]),
        ];
        sort($expected);
        $this->assertSame($expected, $this->allocations($workshop));
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(allocate::class));
    }

    /**
     * With visible groups, people of a group are paired with any group, or with the others only.
     *
     * @param bool $exclude The option to exclude the same group.
     */
    #[DataProvider('exclude_same_group_provider')]
    public function test_visible_groups(bool $exclude): void {
        $workshop = $this->create_live_workshop(
            ['groupmode' => VISIBLEGROUPS],
            ['numofreviews' => 5, 'excludesamegroup' => $exclude]
        );
        [$one, $two, $three, $nogroup] = $students = $this->create_students($workshop, 4);
        $this->create_group($workshop, [$one, $two]);
        $this->create_group($workshop, [$three]);
        $this->submit_in_turn($workshop, $students);

        $expected = $this->everyone_reviews_everyone([$one, $two, $three]);
        if ($exclude) {
            $expected = array_values(array_diff($expected, $this->everyone_reviews_everyone([$one, $two])));
        }
        $this->assertSame($expected, $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_visible_groups()}.
     *
     * @return array
     */
    public static function exclude_same_group_provider(): array {
        return [
            'any group' => [false],
            'other groups only' => [true],
        ];
    }

    /**
     * With visible groups, the group with the lowest average load gives the reviewer.
     */
    public function test_visible_groups_share_the_load(): void {
        $workshop = $this->create_live_workshop(
            ['groupmode' => VISIBLEGROUPS],
            self::PER_SUBMISSION + ['excludesamegroup' => 1]
        );
        [$author, $busy, $free] = $this->create_students($workshop, 3);
        $this->create_group($workshop, [$author]);
        $this->create_group($workshop, [$busy]);
        $this->create_group($workshop, [$free]);
        foreach ([$busy, $free, $author] as $student) {
            $submissions[$student->id] = $this->submit($workshop, $student);
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $generator->create_assessment($submissions[$free->id], $busy->id);
        $generator->create_assessment($submissions[$busy->id], $author->id);
        $this->run_allocations();
        $this->assertContains("$free->id > $author->id", $this->allocations($workshop));
        $this->assertCount(3, $this->allocations($workshop));
    }

    /**
     * Members of a group they may not see are allocated as those of any other.
     */
    public function test_hidden_groups(): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS]);
        [$one, $two] = $this->create_students($workshop, 2);
        $this->create_group($workshop, [$one, $two], GROUPS_VISIBILITY_NONE);
        $this->submit($workshop, $one);
        $this->submit($workshop, $two);

        // The page of an author allocates as that author.
        $this->setUser($one);
        $this->assertSame([], groups_get_all_groups($workshop->course->id, $one->id));
        live_allocation::run($workshop->id, 0);
        $this->assertSame($this->everyone_reviews_everyone([$one, $two]), $this->allocations($workshop));
    }

    /**
     * A grouping leaves out the people and the groups that are not in it.
     *
     * @param int $groupmode The group mode.
     */
    #[DataProvider('grouping_provider')]
    public function test_grouping(int $groupmode): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $workshop = $this->create_live_workshop(['groupmode' => $groupmode], ['numofreviews' => 5]);
        [$one, $two, $three, $outsider] = $students = $this->create_students($workshop, 4);
        $groupings = [];
        foreach ([[[$one, $two], [$three]], [[$one, $three, $outsider]]] as $groups) {
            $grouping = $generator->create_grouping(['courseid' => $workshop->course->id]);
            foreach ($groups as $members) {
                $group = $this->create_group($workshop, $members);
                $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group]);
            }
            $groupings[] = $grouping->id;
        }
        $DB->set_field('course_modules', 'groupingid', $groupings[0], ['id' => $workshop->cm->id]);
        rebuild_course_cache($workshop->course->id, true);

        $this->submit_in_turn($workshop, $students);
        $together = $groupmode == SEPARATEGROUPS ? [$one, $two] : [$one, $two, $three];
        $this->assertSame($this->everyone_reviews_everyone($together), $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_grouping()}.
     *
     * @return array
     */
    public static function grouping_provider(): array {
        return [
            'no groups' => [NOGROUPS],
            'separate groups' => [SEPARATEGROUPS],
        ];
    }

    /**
     * Self-assessments are added once, only while the workshop accepts them, and do not count as a review.
     */
    public function test_self_assessment(): void {
        global $DB;

        $workshop = $this->create_live_workshop(['useselfassessment' => 1], ['addselfassessment' => 1]);
        [$one, $two, $three] = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, [$one]);
        $this->assertSame(["$one->id > $one->id"], $this->allocations($workshop));

        $this->submit_in_turn($workshop, [$two]);
        $expected = [...$this->everyone_reviews_everyone([$one, $two]), "$one->id > $one->id", "$two->id > $two->id"];
        sort($expected);
        $this->assertSame($expected, $this->allocations($workshop));

        $DB->set_field('workshop', 'useselfassessment', 0, ['id' => $workshop->id]);
        $this->submit_in_turn($workshop, [$three]);
        $this->assertNotContains("$three->id > $three->id", $this->allocations($workshop));
        $this->assertCount(5, $this->allocations($workshop));
    }

    /**
     * Somebody with two submissions counts once, with the older one.
     */
    public function test_two_submissions_of_one_author(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$twice, $other] = $this->create_students($workshop, 2);
        $older = $this->submit($workshop, $twice);
        // Core refuses a second submission it can see. Only two requests at the same moment leave two rows.
        $newer = $this->getDataGenerator()->get_plugin_generator('mod_workshop')->create_submission($workshop->id, $twice->id);
        $this->assertGreaterThan($older, $newer);

        $this->submit_in_turn($workshop, [$other]);
        $this->assertSame($this->everyone_reviews_everyone([$twice, $other]), $this->allocations($workshop));
        $this->assertTrue($DB->record_exists('workshop_assessments', ['submissionid' => $older]));
        $this->assertFalse($DB->record_exists('workshop_assessments', ['submissionid' => $newer]));
    }

    /**
     * An allocation leaves the same row as core's.
     */
    public function test_allocations_are_the_rows_of_core(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$one, $two, $three] = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, [$one, $two]);
        $ours = $DB->get_record('workshop_assessments', ['reviewerid' => $one->id], '*', MUST_EXIST);
        $submission = $DB->get_record('workshop_submissions', ['authorid' => $two->id], '*', MUST_EXIST);
        $core = $DB->get_record('workshop_assessments', ['id' => $workshop->add_allocation($submission, $three->id)]);
        foreach (['id', 'reviewerid', 'timecreated'] as $field) {
            unset($ours->$field, $core->$field);
        }
        $this->assertEquals($core, $ours);
    }

    /**
     * One more submission costs a fixed number of queries, however many participants there are.
     */
    public function test_cost_does_not_grow_with_the_class(): void {
        global $DB;

        $costs = [];
        foreach ([5, 60] as $size) {
            $workshop = $this->create_live_workshop([], ['numofreviews' => 3]);
            $students = $this->create_students($workshop, $size);
            $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
            foreach (array_slice($students, 1) as $student) {
                $generator->create_submission($workshop->id, $student->id);
            }
            live_allocation::run($workshop->id, 0);
            $generator->create_submission($workshop->id, $students[0]->id);
            $before = [$DB->perf_get_reads(), $DB->perf_get_writes()];
            live_allocation::run($workshop->id, 0);
            $costs[] = [$DB->perf_get_reads() - $before[0], $DB->perf_get_writes() - $before[1]];
            [$assesses] = $this->loads($workshop, $students);
            $this->assertSame(3, $assesses[0]);
        }
        $this->assertSame($costs[0], $costs[1]);
    }

    /**
     * Allocations of one workshop take turns, and the lock is given back.
     */
    public function test_allocation_runs_under_a_lock_of_the_workshop(): void {
        $workshop = $this->create_live_workshop();
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $asked = [];
        $this->control_locks(function (string $resource, int $timeout) use (&$asked): bool {
            $asked[] = [$resource, $timeout];
            return true;
        });
        $this->assertTrue(live_allocation::run($workshop->id, 7));
        $this->assertCount(2, $this->allocations($workshop));
        $this->assertSame([["workshop_$workshop->id", 7]], $asked);
        $this->assertSame([], test_lock_factory::$held);
    }

    /**
     * A run that does not get the lock allocates nothing and says so.
     */
    public function test_refused_lock(): void {
        $workshop = $this->create_live_workshop();
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $this->control_locks(fn() => false);
        $this->assertFalse(live_allocation::run($workshop->id, 0));
        $this->assertSame([], $this->allocations($workshop));
    }

    /**
     * The phase is read again once the lock is held.
     */
    public function test_phase_is_read_again_under_the_lock(): void {
        $workshop = $this->create_live_workshop();
        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $this->control_locks(function () use ($workshop): bool {
            $workshop->switch_phase(\workshop::PHASE_EVALUATION);
            return true;
        });
        $this->assertTrue(live_allocation::run($workshop->id, 0));
        $this->assertSame([], $this->allocations($workshop));
    }

    /**
     * The row of the workshop is written before the allocations are read, so that another node waits for it.
     */
    public function test_the_row_of_the_workshop_is_held_first(): void {
        global $DB;

        $this->mock_clock_with_frozen(1900000000);
        $workshop = $this->create_live_workshop();
        $DB->set_field(configuration::TABLE, 'timeallocated', null, []);
        live_allocation::run($workshop->id, 0);
        $this->assertEquals(1900000000, $DB->get_field(configuration::TABLE, 'timeallocated', ['workshopid' => $workshop->id]));

        $source = file_get_contents((new \ReflectionClass(live_allocation::class))->getFileName());
        $order = array_map(
            fn(string $token): int => strpos($source, $token) ?: $this->fail("$token is missing."),
            ['start_delegated_transaction()', "'timeallocated'", 'self::allocate(', 'allow_commit()', '$lock->release()']
        );
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
    }

    /**
     * A run that fails leaves neither allocations nor notifications, and gives the lock back.
     *
     * @param string|null $settings The stored settings.
     */
    #[DataProvider('unreadable_settings_provider')]
    public function test_failed_run_leaves_nothing(?string $settings): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 2);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $DB->set_field(configuration::TABLE, 'settings', $settings, ['workshopid' => $workshop->id]);
        $this->control_locks(fn() => true);
        try {
            live_allocation::run($workshop->id, 0);
            $this->fail('Settings that cannot be read must stop the run.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('value of the num', $e->getMessage());
        }
        $this->assertSame([], test_lock_factory::$held);
        $this->assertFalse($DB->is_transaction_started());
        $this->assertSame([], $this->allocations($workshop));
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(notify_reviewers::class));

        // Saving the form again puts it right.
        configuration::save($workshop->id, (object) ['enabled' => 1, 'numofreviews' => 2, 'numper' => 1]);
        $this->run_allocations();
        $this->assertSame($this->everyone_reviews_everyone($students), $this->allocations($workshop));
    }

    /**
     * Data for {@see self::test_failed_run_leaves_nothing()}.
     *
     * @return array
     */
    public static function unreadable_settings_provider(): array {
        return [
            'never stored' => [null],
            'not JSON' => ['x'],
            'numbers missing' => ['{"numofreviews":null,"numper":null}'],
            'unknown way of counting' => ['{"numofreviews":2,"numper":9}'],
        ];
    }
}
