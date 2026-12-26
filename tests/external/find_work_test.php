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
        test_lock_factory::$answer = function (string $resource, int $timeout): bool {
            $this->assertLessThanOrEqual(10, $timeout);
            return false;
        };
        $response = $this->call($workshop, $student);
        $this->assertFalse($response['error']);
        $this->assertSame(['searching', true], [$response['data']['state'], $response['data']['searching']]);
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
