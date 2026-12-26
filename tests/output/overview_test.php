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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\local\configuration;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/live/lib.php');
require_once(__DIR__ . '/../fixtures/live_workshop.php');

/**
 * Tests the summary a teacher sees above the settings.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(overview::class)]
#[CoversClass(\workshop_live_allocator::class)]
final class overview_test extends \advanced_testcase {
    use live_workshop;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    /**
     * Opens the settings page.
     *
     * @param \workshop $workshop The workshop.
     * @return string HTML
     */
    private function page(\workshop $workshop): string {
        global $PAGE;

        $PAGE = new \moodle_page();
        $PAGE->set_url($workshop->allocation_url('live'));
        $PAGE->set_cm($workshop->cm, $workshop->course);
        $allocator = $this->load_workshop($workshop->id)->allocator_instance('live');
        $allocator->init();
        return $allocator->ui();
    }

    /**
     * The summary names who was left out and who has too many, with a link to their submission.
     */
    public function test_who_was_left_out_and_who_has_too_many(): void {
        $workshop = $this->create_live_workshop([], ['enabled' => 0]);
        [$many, $enough, $idle] = $students = $this->create_students($workshop, 3);
        foreach ($students as $student) {
            $submissions[$student->id] = $this->submit($workshop, $student);
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $generator->create_assessment($submissions[$enough->id], $many->id);
        $generator->create_assessment($submissions[$idle->id], $many->id);
        $generator->create_assessment($submissions[$idle->id], $enough->id);

        $this->setAdminUser();
        $overview = new overview($workshop);
        $this->assertSame(3, $overview->participants);
        $this->assertEquals([$idle->id], $overview->idle);
        $this->assertEquals([$many->id => 2], $overview->overloaded);
        $this->assertEquals([$many->id], $overview->unreviewed);

        // Saving allocates only when the task runs, so the page still shows it.
        configuration::save($workshop->id, (object) ['enabled' => 1, 'numofreviews' => 1, 'numper' => 2]);
        $html = $this->page($workshop);
        $this->assertStringContainsString('Participants with nothing to assess: 1', $html);
        $this->assertStringContainsString('Participants with more submissions than configured: 1', $html);
        $this->assertStringContainsString('Submissions without a reviewer: 1', $html);
        $this->assertStringContainsString('id=' . $submissions[$idle->id] . '">' . fullname($idle) . '</a>', $html);
        $this->assertStringContainsString(fullname($many) . '</a> (2)', $html);
        $this->assertStringContainsString('method=manual', $html);
    }

    /**
     * Counting per submission, somebody with two is not above any number.
     */
    public function test_nobody_has_too_many_per_submission(): void {
        $workshop = $this->create_live_workshop([], ['numper' => 1, 'atleastone' => 1]);
        $students = $this->create_students($workshop, 4);
        $this->submit_in_turn($workshop, $students);
        [$assesses] = $this->loads($workshop, $students);
        $this->assertGreaterThan(1, max($assesses));
        $this->setAdminUser();
        $this->assertSame([], (new overview($workshop))->overloaded);
    }

    /**
     * When nothing is wrong the page says so, and with nobody or no allocation it says nothing.
     */
    public function test_quiet_situations(): void {
        $workshop = $this->create_live_workshop();
        $this->setAdminUser();
        $region = 'workshopallocation_live-overview';
        $this->assertStringNotContainsString($region, $this->page($workshop));

        foreach ($this->create_students($workshop, 2) as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        $this->setAdminUser();
        $this->assertStringContainsString('Participants who have submitted: 2.', $this->page($workshop));

        configuration::save($workshop->id, (object) ['enabled' => 1, 'numofreviews' => 0, 'numper' => 2]);
        $this->assertStringNotContainsString($region, $this->page($workshop));
        configuration::save($workshop->id, (object) ['enabled' => 0, 'numofreviews' => 1, 'numper' => 2]);
        $this->assertStringNotContainsString($region, $this->page($workshop));
    }

    /**
     * With separate groups, a teacher limited to their groups sees nobody else.
     */
    public function test_separate_groups_limit_the_names(): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS]);
        [$mine, $other] = $this->create_students($workshop, 2);
        $teacher = $this->getDataGenerator()->create_and_enrol($workshop->course, 'teacher');
        $this->create_group($workshop, [$mine, $teacher]);
        $this->create_group($workshop, [$other]);
        $this->submit_in_turn($workshop, [$mine, $other]);

        $this->setUser($teacher);
        $this->assertTrue(has_capability('mod/workshop:allocate', $workshop->context));
        $overview = new overview($workshop);
        $this->assertEquals([[$mine->id], [$mine->id], 1], [$overview->idle, $overview->unreviewed, $overview->participants]);
        $html = $this->page($workshop);
        $this->assertStringContainsString(fullname($mine), $html);
        $this->assertStringNotContainsString(fullname($other), $html);

        $this->setAdminUser();
        $this->assertCount(2, (new overview($workshop))->idle);
    }

    /**
     * Without the right to see hidden groups, a teacher sees nobody through a group that hides its members.
     *
     * @param int $visibility One of the GROUPS_VISIBILITY_ constants.
     * @param bool $seen Whether its members may be listed.
     */
    #[DataProvider('visibility_provider')]
    public function test_hidden_groups_name_nobody(int $visibility, bool $seen): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS]);
        $mine = $this->create_students($workshop, 1)[0];
        $teacher = $this->getDataGenerator()->create_and_enrol($workshop->course, 'teacher');
        $groupid = $this->create_group($workshop, [$mine, $teacher], $visibility);
        $this->submit_in_turn($workshop, [$mine]);

        $this->setUser($teacher);
        $course = \core\context\course::instance($workshop->course->id);
        $this->assertTrue(has_capability('moodle/course:viewhiddengroups', $course));
        $this->assertEquals([$mine->id], (new overview($workshop))->idle);

        $this->prohibit($workshop, $teacher, 'moodle/course:viewhiddengroups');
        $this->setUser($teacher);
        $this->assertTrue(has_capability('mod/workshop:allocate', $workshop->context));
        // The groups core offers this teacher in the list of the manual allocation.
        $this->assertSame($seen, isset(groups_get_activity_allowed_groups($workshop->cm)[$groupid]));
        $overview = new overview($workshop);
        $this->assertEquals($seen ? [$mine->id] : [], $overview->idle);
        $this->assertSame($seen ? 1 : 0, $overview->participants);
        $this->assertSame($seen, str_contains($this->page($workshop), fullname($mine)));
    }

    /**
     * Data for {@see self::test_hidden_groups_name_nobody()}.
     *
     * @return array
     */
    public static function visibility_provider(): array {
        return [
            'everybody sees the group' => [GROUPS_VISIBILITY_ALL, true],
            'members see each other' => [GROUPS_VISIBILITY_MEMBERS, true],
            'members see only themselves' => [GROUPS_VISIBILITY_OWN, false],
            'nobody sees the group' => [GROUPS_VISIBILITY_NONE, false],
        ];
    }

    /**
     * A long list is cut, and says how many more there are.
     */
    public function test_long_lists_are_cut(): void {
        $workshop = $this->create_live_workshop(['groupmode' => SEPARATEGROUPS]);
        foreach ($this->create_students($workshop, 23) as $student) {
            $this->submit($workshop, $student);
        }
        $this->run_allocations();
        $this->setAdminUser();
        $context = (new overview($workshop))->export_for_template(new \core_renderer(new \moodle_page(), RENDERER_TARGET_GENERAL));
        $this->assertSame([20, 3], [count($context['lines'][0]['people']), $context['lines'][0]['more']]);
        $this->assertStringContainsString('and 3 more', $this->page($workshop));
    }
}
