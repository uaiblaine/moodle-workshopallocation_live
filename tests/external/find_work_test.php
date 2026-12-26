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

namespace workshopallocation_live\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\fixtures\test_lock_factory;
use workshopallocation_live\local\configuration;
use workshopallocation_live\local\live_allocation;
use workshopallocation_live\local\participant;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once(__DIR__ . '/../fixtures/live_workshop.php');
require_once(__DIR__ . '/../fixtures/test_lock_factory.php');

/**
 * Tests the external function that looks for something to assess.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(find_work::class)]
#[CoversClass(live_allocation::class)]
final class find_work_test extends \advanced_testcase {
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
     * Calls the function as the page does.
     *
     * @param \workshop $workshop The workshop.
     * @param \stdClass $user The user.
     * @return array The response.
     */
    private function call(\workshop $workshop, \stdClass $user): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('workshopallocation_live_find_work', ['cmid' => $workshop->cm->id], true);
    }

    /**
     * The author gets something to assess at once, before any task runs.
     */
    public function test_author_gets_work_at_once(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        $this->submit($workshop, $one);
        $response = $this->call($workshop, $one);
        $this->assertFalse($response['error']);
        $this->assertSame(['waiting', false, ''], [
            $response['data']['state'], $response['data']['searching'], $response['data']['button'],
        ]);

        $this->submit($workshop, $two);
        $DB->set_field('workshop_submissions', 'title', 'Fish & chips < 3', ['authorid' => $one->id]);
        $response = $this->call($workshop, $two);
        $this->assertFalse($response['error']);
        $this->assertSame('assess', $response['data']['state']);
        $this->assertSame('Assess “Fish & chips < 3”', $response['data']['title']);
        $id = $DB->get_field('workshop_assessments', 'id', ['reviewerid' => $two->id], MUST_EXIST);
        $this->assertStringEndsWith("/mod/workshop/assessment.php?asid=$id", $response['data']['url']);
        $this->assertSame($this->everyone_reviews_everyone([$one, $two]), $this->allocations($workshop));
    }

    /**
     * A busy workshop asks the page to come back, after a wait a person can bear.
     */
    public function test_busy_workshop(): void {
        global $CFG;

        $workshop = $this->create_live_workshop();
        $student = $this->create_students($workshop, 1)[0];
        $this->submit($workshop, $student);
        $CFG->lock_factory = '\\' . test_lock_factory::class;
        test_lock_factory::$answer = function (string $resource, int $timeout, int $lifetime): bool {
            $this->assertLessThanOrEqual(10, $timeout);
            // A process that dies must not hold anybody for the day that is core's default.
            $this->assertLessThanOrEqual(HOURSECS, $lifetime);
            return !str_starts_with($resource, 'workshop_');
        };
        $response = $this->call($workshop, $student);
        $this->assertFalse($response['error']);
        $this->assertSame(['searching', true], [$response['data']['state'], $response['data']['searching']]);
        $this->assertSame([], test_lock_factory::$held);
    }

    /**
     * While one request of a person waits for the workshop, another one of the same person is answered at once.
     */
    public function test_one_request_at_a_time_for_each_person(): void {
        global $CFG;

        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        $this->submit($workshop, $one);
        $this->submit($workshop, $two);
        $CFG->lock_factory = '\\' . test_lock_factory::class;
        $asked = [];
        $busy = "user_$one->id";
        test_lock_factory::$answer = function (string $resource, int $timeout) use (&$asked, $busy): bool {
            $asked[$resource] = $timeout;
            return $resource !== $busy;
        };
        $response = $this->call($workshop, $one);
        $this->assertFalse($response['error']);
        $this->assertSame(['searching', true], [$response['data']['state'], $response['data']['searching']]);
        $this->assertSame([$busy => 0], $asked);
        $this->assertSame([], $this->allocations($workshop));

        // Somebody else is not held back, nor is the same person afterwards.
        $this->assertSame('assess', $this->call($workshop, $two)['data']['state']);
        $this->assertSame([], test_lock_factory::$held);
        $this->assertSame('assess', $this->call($workshop, $one)['data']['state']);
    }

    /**
     * Asking again does not repeat an allocation that has just seen every submission.
     */
    public function test_nothing_new_is_not_looked_for_again(): void {
        global $CFG, $DB;

        $clock = $this->mock_clock_with_frozen(time() + HOURSECS);
        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        // Core dates a submission by the clock of the machine that receives it.
        $submit = function (\stdClass $student, int $behind) use ($workshop, $clock, $DB): void {
            $id = $this->submit($workshop, $student);
            $DB->set_field('workshop_submissions', 'timecreated', $clock->time() - $behind, ['id' => $id]);
        };
        $CFG->lock_factory = '\\' . test_lock_factory::class;
        $runs = 0;
        test_lock_factory::$answer = function (string $resource) use (&$runs): bool {
            $runs += str_starts_with($resource, 'workshop_') ? 1 : 0;
            return true;
        };
        $asks = function (\stdClass $student) use ($workshop, &$runs): array {
            $runs = 0;
            $data = $this->call($workshop, $student)['data'];
            return [$runs, $data['state'], $data['searching']];
        };

        // The settings were saved, and the workshop allocated, in the same second as this submission.
        $submit($one, 0);
        $this->assertSame([1, 'waiting', false], $asks($one));
        $clock->bump(6);
        $this->assertSame([1, 'waiting', false], $asks($one));
        $clock->bump(9);
        $this->assertSame([0, 'waiting', false], $asks($one));
        $clock->bump(1);
        $this->assertSame([1, 'waiting', false], $asks($one));

        // A new submission is something new, however recent the last allocation is, from a machine that is behind too.
        $submit($two, 5);
        $this->assertSame([1, 'assess', false], $asks($one));
        $this->assertTrue($DB->record_exists('workshop_assessments', ['reviewerid' => $two->id]));
    }

    /**
     * Only somebody who is waiting starts an allocation.
     */
    public function test_others_start_nothing(): void {
        global $CFG;

        $workshop = $this->create_live_workshop();
        [$one, $two, $idle] = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, [$one, $two]);
        $CFG->lock_factory = '\\' . test_lock_factory::class;
        test_lock_factory::$answer = fn() => $this->fail('Nothing to allocate.');

        $this->assertSame('assess', $this->call($workshop, $one)['data']['state']);
        $this->assertSame('nothing', $this->call($workshop, $idle)['data']['state']);

        // Two reviews each, and only one of them has arrived.
        configuration::save($workshop->id, (object) ['enabled' => 1, 'numofreviews' => 2, 'numper' => 2]);
        $this->assertSame(1, (new participant($workshop, $one->id))->missing);
        $this->assertSame('assess', $this->call($workshop, $one)['data']['state']);
        configuration::save($workshop->id, (object) ['enabled' => 0, 'numofreviews' => 2, 'numper' => 2]);
        $this->assertSame('nothing', $this->call($workshop, $one)['data']['state']);
    }

    /**
     * People outside a course do not learn which of its activities is a workshop.
     */
    public function test_the_kind_of_activity_is_not_told_outside_the_course(): void {
        $workshop = $this->create_live_workshop();
        $student = $this->create_students($workshop, 1)[0];
        $page = $this->getDataGenerator()->create_module('page', ['course' => $workshop->course->id]);
        $answer = function (int $cmid, \stdClass $user): string {
            $this->setUser($user);
            $_POST['sesskey'] = sesskey();
            return external_api::call_external_function(
                'workshopallocation_live_find_work',
                ['cmid' => $cmid],
                true
            )['exception']->errorcode;
        };
        $outsider = $this->getDataGenerator()->create_user();
        $this->assertSame('requireloginerror', $answer($workshop->cm->id, $outsider));
        $this->assertSame('requireloginerror', $answer($page->cmid, $outsider));
        $this->assertSame('invalidcoursemoduleid', $answer($page->cmid, $student));
    }

    /**
     * People outside the course, and those who may not assess, are refused.
     */
    public function test_refusals(): void {
        $workshop = $this->create_live_workshop();
        [$student, $noassess] = $this->create_students($workshop, 2);
        $this->submit($workshop, $student);
        $this->submit($workshop, $noassess);
        $this->prohibit($workshop, $noassess, 'mod/workshop:peerassess');

        $this->assertSame('nopermissions', $this->call($workshop, $noassess)['exception']->errorcode);
        $this->assertTrue($this->call($workshop, $this->getDataGenerator()->create_user())['error']);
        $this->assertTrue($this->call($workshop, guest_user())['error']);
        $this->assertSame([], $this->allocations($workshop));

        $this->assertFalse($this->call($workshop, $student)['error']);
    }
}
