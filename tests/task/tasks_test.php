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

namespace workshopallocation_live\task;

use PHPUnit\Framework\Attributes\CoversClass;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\fixtures\scripted_condition;
use workshopallocation_live\fixtures\test_lock_factory;
use workshopallocation_live\local\configuration;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once(__DIR__ . '/../fixtures/live_workshop.php');
require_once(__DIR__ . '/../fixtures/scripted_condition.php');
require_once(__DIR__ . '/../fixtures/test_lock_factory.php');

/**
 * Tests the tasks.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(allocate::class)]
#[CoversClass(check_waiting::class)]
#[CoversClass(notify_reviewers::class)]
final class tasks_test extends \advanced_testcase {
    use live_workshop;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    #[\Override]
    protected function tearDown(): void {
        test_lock_factory::$answer = null;
        test_lock_factory::$held = [];
        parent::tearDown();
    }

    /**
     * Runs the scheduled task.
     *
     * @return string What it printed.
     */
    private function check(): string {
        ob_start();
        (new check_waiting())->execute();
        return ob_get_clean();
    }

    /**
     * Runs the queued notifications.
     *
     * @return array The messages sent, the recipient as key.
     */
    private function sent(): array {
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(notify_reviewers::class);
        $messages = $sink->get_messages_by_component('workshopallocation_live');
        $sink->close();
        $this->assertCount(count($messages), array_unique(array_column($messages, 'useridto')));
        return array_column($messages, null, 'useridto');
    }

    /**
     * A task that does not get the lock fails, so that cron repeats it.
     */
    public function test_allocation_is_repeated_when_the_workshop_is_busy(): void {
        global $CFG;

        $workshop = $this->create_live_workshop();
        $CFG->lock_factory = '\\' . test_lock_factory::class;
        test_lock_factory::$answer = fn() => false;
        $task = new allocate();
        $task->set_custom_data(['workshopid' => $workshop->id]);
        try {
            $task->execute();
            $this->fail('The task must not finish without allocating.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
        }
    }

    /**
     * Tasks of a workshop that was deleted finish quietly.
     */
    public function test_tasks_of_a_deleted_workshop(): void {
        $workshop = $this->create_live_workshop();
        $user = $this->create_students($workshop, 1)[0];
        \core_courseformat\formatactions::cm($workshop->course)->delete($workshop->cm->id);
        foreach ([new allocate(), new notify_reviewers()] as $task) {
            $task->set_custom_data(['workshopid' => $workshop->id, 'reviewerids' => [$user->id]]);
            $task->execute();
        }
        $this->assertSame([], $this->sent());
    }

    /**
     * The scheduled task finds people who can be paired after a change that no event reports to the plugin.
     */
    public function test_check_finds_waiting_participants(): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS]);
        $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $students);
        $this->check();
        $this->assertSame([], $this->allocations($workshop));

        $this->create_group($workshop, $students);
        $this->assertSame('', $this->check());
        $this->assertSame($this->everyone_reviews_everyone($students), $this->allocations($workshop));
    }

    /**
     * Workshops of hidden and finished courses are left out, and one that fails does not stop the next.
     */
    public function test_check_leaves_out_unused_courses_and_goes_on_after_a_failure(): void {
        global $DB;

        $workshops = [];
        foreach (['broken', 'hidden', 'finished', 'running'] as $name) {
            $workshops[$name] = $this->create_live_workshop();
        }
        foreach ($workshops as $workshop) {
            foreach ($this->create_students($workshop, 2) as $student) {
                $this->submit($workshop, $student);
            }
        }
        $DB->set_field(configuration::TABLE, 'settings', 'x', ['workshopid' => $workshops['broken']->id]);
        $DB->set_field('course', 'visible', 0, ['id' => $workshops['hidden']->course->id]);
        $DB->set_field('course', 'enddate', time() - 60, ['id' => $workshops['finished']->course->id]);
        $DB->set_field('course', 'enddate', time() + 60, ['id' => $workshops['running']->course->id]);

        $this->assertStringContainsString("Workshop {$workshops['broken']->id}: ", $this->check());
        $this->assertSame(
            ['broken' => 0, 'hidden' => 0, 'finished' => 0, 'running' => 2],
            array_map(fn($workshop) => count($workshop->get_allocations()), $workshops)
        );
    }

    /**
     * Everybody who receives something is told once, the one who was waiting included.
     */
    public function test_everybody_who_receives_something_is_notified(): void {
        $workshop = $this->create_live_workshop(['name' => 'Texts & ideas < 3']);
        [$first, $second] = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, [$first]);
        $this->assertSame([], $this->sent());

        $this->submit_in_turn($workshop, [$second]);
        $messages = $this->sent();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($messages));
        $message = $messages[$first->id];
        $this->assertSame('allocated', $message->eventtype);
        $this->assertSame("Assess “Work of {$second->username}”: Texts & ideas < 3", $message->subject);
        $this->assertStringContainsString('/mod/workshop/assessment.php?asid=', $message->contexturl);
        $this->assertSame(\core_user::NOREPLY_USER, (int) $message->useridfrom);
    }

    /**
     * A self-assessment is not announced.
     */
    public function test_self_assessment_is_not_notified(): void {
        $workshop = $this->create_live_workshop(['useselfassessment' => 1], ['addselfassessment' => 1]);
        $this->submit_in_turn($workshop, $this->create_students($workshop, 1));
        $this->assertCount(1, $this->allocations($workshop));
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(notify_reviewers::class));
    }

    /**
     * Somebody who receives several is told once, with the number.
     */
    public function test_several_submissions_make_one_notification(): void {
        $workshop = $this->create_live_workshop([], ['numofreviews' => 2]);
        $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        $messages = $this->sent();
        $this->assertCount(3, $messages);
        $this->assertStringStartsWith('You have 2 submissions to assess: ', $messages[$students[0]->id]->subject);
    }

    /**
     * Two allocations before the notifications go out make one notification, with everything received.
     */
    public function test_two_allocations_make_one_notification(): void {
        $workshop = $this->create_live_workshop([], ['numofreviews' => 2]);
        $other = $this->create_live_workshop();
        [$one, $two, $three] = $students = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, $students);
        // A later notification of another workshop says nothing about this one.
        $this->getDataGenerator()->enrol_user($three->id, $other->course->id, 'student');
        $this->submit_in_turn($other, [$three, ...$this->create_students($other, 1)]);
        $this->assertCount(3, \core\task\manager::get_adhoc_tasks(notify_reviewers::class));

        $sink = $this->redirectMessages();
        $this->runAdhocTasks(notify_reviewers::class);
        $subjects = [];
        foreach ($sink->get_messages_by_component('workshopallocation_live') as $message) {
            $subjects[$message->useridto][] = $message->subject;
        }
        $sink->close();
        $both = "You have 2 submissions to assess: $workshop->name";
        $this->assertSame([$both], $subjects[$one->id]);
        $this->assertSame([$both], $subjects[$two->id]);
        $this->assertCount(2, $subjects[$three->id]);
        $this->assertContains($both, $subjects[$three->id]);
    }

    /**
     * Nobody is told about something they already assessed, cannot open or can no longer assess.
     */
    public function test_out_of_date_notifications_are_not_sent(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$done, $suspended, $left, $restricted, $told] = $students = $this->create_students($workshop, 5);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        $DB->set_field('workshop_assessments', 'grade', 80, ['reviewerid' => $done->id]);
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $left->id]);
        $availability = json_encode(\core_availability\tree::get_root_json([
            \availability_group\condition::get_json($this->create_group($workshop, [$done, $suspended, $left, $told])),
        ]));
        $DB->set_field('course_modules', 'availability', $availability, ['id' => $workshop->cm->id]);
        rebuild_course_cache($workshop->course->id, true);
        $this->assertSame([(int) $told->id], array_map('intval', array_keys($this->sent())));

        foreach (['assessmentend' => time() - 60, 'phase' => \workshop::PHASE_CLOSED] as $field => $value) {
            $task = new notify_reviewers();
            $task->set_custom_data(['workshopid' => $workshop->id, 'reviewerids' => [$told->id]]);
            \core\task\manager::queue_adhoc_task($task);
            $DB->set_field('workshop', $field, $value, ['id' => $workshop->id]);
            $this->assertSame([], $this->sent());
        }
    }

    /**
     * While the course is hidden, only those who can open it are told whose work they received.
     */
    public function test_hidden_course_is_not_notified(): void {
        $workshop = $this->create_live_workshop();
        [$student, $assistant] = $students = $this->create_students($workshop, 2);
        $context = \core\context\course::instance($workshop->course->id);
        $role = $this->getDataGenerator()->create_role();
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $role, $context);
        role_assign($role, $assistant->id, $context);
        $this->submit_in_turn($workshop, $students);
        $this->assertCount(2, $this->allocations($workshop));

        course_change_visibility($workshop->course->id, false);
        // What core answers about the activity says nothing about the course.
        $this->assertTrue(\core_availability\info_module::is_user_visible($workshop->cm->id, $student->id));
        $this->assertSame([(int) $assistant->id], array_map('intval', array_keys($this->sent())));
    }

    /**
     * What each person may open is asked in their own name, and nobody stays as the current user.
     */
    public function test_each_person_is_checked_as_themselves(): void {
        global $USER;

        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        // An access restriction of another plugin may look at the current user, not at the one it is asked about.
        scripted_condition::restrict($workshop, function (int $userid): bool {
            global $USER;
            return $USER->id == $userid;
        });
        $this->assertFalse(\core_availability\info_module::is_user_visible($workshop->cm->id, $students[0]->id));

        [$task] = array_values(\core\task\manager::get_adhoc_tasks(notify_reviewers::class));
        $this->assertEqualsCanonicalizing(array_column($students, 'id'), $task->get_custom_data()->reviewerids);
        $sink = $this->redirectMessages();
        $task->execute();
        $this->assertCount(3, $sink->get_messages_by_component('workshopallocation_live'));
        $sink->close();
        $this->assertEquals(get_admin()->id, $USER->id);
    }

    /**
     * Somebody who assessed what they had, and waits for more, is not told to assess.
     */
    public function test_nothing_left_to_assess_is_not_notified(): void {
        global $DB;

        $workshop = $this->create_live_workshop([], ['numofreviews' => 2]);
        [$done, $told] = $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $students);
        $DB->set_field('workshop_assessments', 'grade', 80, ['reviewerid' => $done->id]);
        $this->assertSame([(int) $told->id], array_map('intval', array_keys($this->sent())));
    }

    /**
     * A large class is notified by several tasks.
     */
    public function test_notifications_are_queued_in_parts(): void {
        notify_reviewers::queue(1, [...range(1, 250), 1, 2]);
        $tasks = \core\task\manager::get_adhoc_tasks(notify_reviewers::class);
        $sizes = array_map(fn($task) => count($task->get_custom_data()->reviewerids), $tasks);
        rsort($sizes);
        $this->assertSame([100, 100, 50], $sizes);
    }

    /**
     * Each task has a name.
     */
    public function test_tasks_have_names(): void {
        $names = array_map(fn($task) => $task->get_name(), [new allocate(), new check_waiting(), new notify_reviewers()]);
        $this->assertCount(3, array_unique(array_filter($names)));
    }
}
