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
use workshopallocation_live\hook_callbacks;
use workshopallocation_live\local\participant;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once(__DIR__ . '/../fixtures/live_workshop.php');

/**
 * Tests what the page of a submission tells its author.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(panel::class)]
#[CoversClass(participant::class)]
#[CoversClass(hook_callbacks::class)]
final class panel_test extends \advanced_testcase {
    use live_workshop;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    /**
     * Prints the end of the page of a submission.
     *
     * @param \workshop $workshop The workshop.
     * @param \stdClass $user Who looks at the page.
     * @param array $params The parameters of the page.
     * @param string $pagetype The page type.
     * @return array The HTML the plugin adds, and whether it calls its script.
     */
    private function page(
        \workshop $workshop,
        \stdClass $user,
        array $params = [],
        string $pagetype = 'mod-workshop-submission'
    ): array {
        global $PAGE;

        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/workshop/submission.php', $params + ['cmid' => $workshop->cm->id, 'id' => 0]);
        $PAGE->set_cm($workshop->cm, $workshop->course);
        $PAGE->set_pagetype($pagetype);
        $hook = new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_footer_html_generation($hook);
        $script = $PAGE->requires->get_end_code();
        return [$hook->get_output(), str_contains($script, 'workshopallocation_live/panel')];
    }

    /**
     * Each situation has its state, and a button only when there is something to do.
     *
     * @param array $change Fields of the workshop to change after the allocation.
     * @param bool $partner Whether somebody else has submitted.
     * @param string $state The state expected.
     * @param string $button The button expected.
     */
    #[DataProvider('states_provider')]
    public function test_states(array $change, bool $partner, string $state, string $button): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $partner ? $students : [$students[0]]);
        $DB->update_record('workshop', (object) ($change + ['id' => $workshop->id]));
        $workshop = $this->load_workshop($workshop->id);

        $this->setUser($students[0]);
        $panel = new panel(new participant($workshop, $students[0]->id));
        $context = $panel->export_for_template(new \core_renderer(new \moodle_page(), RENDERER_TARGET_GENERAL));
        $this->assertSame($state, $context['state']);
        $this->assertSame($button, $context['button']);
        if ($state !== participant::NOTHING) {
            $this->assertNotSame('', $context['title']);
            $this->assertNotSame('', $context['description']);
            $label = $button === '' ? 'labelfornow' : 'labelnow';
            $this->assertSame(get_string($label, 'workshopallocation_live'), $context['label']);
        }
    }

    /**
     * Data for {@see self::test_states()}.
     *
     * @return array
     */
    public static function states_provider(): array {
        $past = time() - 3600;
        $future = time() + 3600;
        return [
            'something to assess' => [['assessmentend' => $future], true, participant::ASSESS, 'Assess now'],
            'nobody else yet' => [['assessmentend' => 0], false, participant::WAITING, ''],
            'not open' => [['assessmentstart' => $future], true, participant::NOT_OPEN, ''],
            'too late, with work' => [['assessmentend' => $past], true, participant::CLOSED, ''],
            'too late, without work' => [['assessmentend' => $past], false, participant::CLOSED, ''],
            'other phase' => [['phase' => 40], true, participant::NOTHING, ''],
            'late submissions turned off' => [['latesubmissions' => 0], true, participant::NOTHING, ''],
        ];
    }

    /**
     * Somebody nobody can be paired with is told what is missing, and not to wait.
     *
     * @param array $fields Fields of the workshop module.
     * @param bool $grouping Whether the activity is for the groups of a grouping.
     */
    #[DataProvider('outside_provider')]
    public function test_people_outside_the_groups_are_told_so(array $fields, bool $grouping): void {
        global $DB;

        $workshop = $this->create_live_workshop($fields);
        [$inside, $outside] = $this->create_students($workshop, 2);
        $groupid = $this->create_group($workshop, [$inside]);
        if ($grouping) {
            $id = $this->getDataGenerator()->create_grouping(['courseid' => $workshop->course->id])->id;
            groups_assign_grouping($id, $groupid);
            $DB->set_field('course_modules', 'groupingid', $id, ['id' => $workshop->cm->id]);
            rebuild_course_cache($workshop->course->id, true);
            $this->create_group($workshop, [$outside]);
        }
        $this->submit_in_turn($workshop, [$inside, $outside]);
        $workshop = $this->load_workshop($workshop->id);

        $this->assertSame(participant::WAITING, (new participant($workshop, $inside->id))->state);
        $this->assertSame(participant::OUTSIDE, (new participant($workshop, $outside->id))->state);
        [$html] = $this->page($workshop, $outside);
        $this->assertStringContainsString('data-state="outside"', $html);
        $this->assertStringContainsString(get_string('titleoutside', 'workshopallocation_live'), $html);
        $this->assertStringNotContainsString(get_string('textwaiting', 'workshopallocation_live'), $html);

        $this->getDataGenerator()->create_group_member(['groupid' => $groupid, 'userid' => $outside->id]);
        $this->assertSame(participant::WAITING, (new participant($workshop, $outside->id))->state);
    }

    /**
     * Data for {@see self::test_people_outside_the_groups_are_told_so()}.
     *
     * @return array
     */
    public static function outside_provider(): array {
        return [
            'separate groups' => [['groupmode' => SEPARATEGROUPS], false],
            'visible groups' => [['groupmode' => VISIBLEGROUPS], false],
            'a grouping without group mode' => [[], true],
        ];
    }

    /**
     * Somebody who left the course is told nothing, even where guests may enter.
     */
    public function test_people_who_left_are_told_nothing(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        $student = $this->create_students($workshop, 1)[0];
        $this->submit($workshop, $student);
        $this->assertSame(participant::WAITING, (new participant($workshop, $student->id))->state);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $student->id]);
        $this->setUser($student);
        $this->assertTrue(has_capability('mod/workshop:peerassess', $workshop->context, $student->id));
        $this->assertSame(participant::NOTHING, (new participant($workshop, $student->id))->state);
    }

    /**
     * The example submissions come first when the workshop asks for them.
     */
    public function test_examples_come_first(): void {
        global $DB;

        $workshop = $this->create_live_workshop(['useexamples' => 1, 'examplesmode' => \workshop::EXAMPLES_BEFORE_ASSESSMENT]);
        $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $students);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $this->setUser($students[0]);
        $this->assertSame(participant::ASSESS, (new participant($workshop, $students[0]->id))->state);

        $generator->create_submission($workshop->id, get_admin()->id, ['example' => 1]);
        // Core does not name the submissions before that, and neither does the panel.
        foreach ([0, time() + 3600] as $start) {
            $DB->set_field('workshop', 'assessmentstart', $start, ['id' => $workshop->id]);
            $participant = new participant($this->load_workshop($workshop->id), $students[0]->id);
            $this->assertSame(participant::EXAMPLES, $participant->state);
            $panel = new panel($participant);
            $this->assertStringNotContainsString($students[1]->username, $panel->title() . $panel->description());
        }
    }

    /**
     * Somebody who lost the right to assess is told nothing.
     */
    public function test_state_without_the_right_to_assess(): void {
        $workshop = $this->create_live_workshop();
        $students = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, $students);
        $this->assertSame(participant::ASSESS, (new participant($workshop, $students[0]->id))->state);
        $this->prohibit($workshop, $students[0], 'mod/workshop:peerassess');
        $this->assertSame(participant::NOTHING, (new participant($workshop, $students[0]->id))->state);
    }

    /**
     * What is assessed leaves the panel, and what is still to come is announced.
     */
    public function test_progress(): void {
        global $DB;

        $workshop = $this->create_live_workshop([], ['numofreviews' => 2]);
        [$one, $two, $three] = $this->create_students($workshop, 3);
        $this->submit_in_turn($workshop, [$one, $two]);
        $this->setUser($one);
        $participant = new participant($workshop, $one->id);
        $this->assertSame([1, 1], [count($participant->pending), $participant->missing]);
        $this->assertStringContainsString('still to come: 1', (new panel($participant))->description());

        $DB->set_field('workshop_assessments', 'grade', 80, ['reviewerid' => $one->id]);
        $this->assertSame(participant::WAITING, (new participant($workshop, $one->id))->state);

        $this->submit_in_turn($workshop, [$three]);
        $this->setUser($one);
        $participant = new participant($workshop, $one->id);
        $this->assertSame(participant::ASSESS, $participant->state);
        $this->assertSame(["Work of $three->username"], array_values($participant->pending));

        $DB->set_field('workshop_assessments', 'grade', 80, ['reviewerid' => $one->id]);
        $this->assertSame(participant::NOTHING, (new participant($workshop, $one->id))->state);
    }

    /**
     * The page of the author has the panel, which looks for work only when there is none.
     */
    public function test_page_of_the_author(): void {
        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        $id = $this->submit($workshop, $one);
        [$html, $script] = $this->page($workshop, $one, ['id' => $id]);
        $this->assertStringContainsString('data-state="searching"', $html);
        $this->assertStringContainsString(get_string('labelwait', 'workshopallocation_live'), $html);
        $this->assertTrue($script);

        $this->submit_in_turn($workshop, [$two]);
        foreach ([['id' => $id], []] as $params) {
            [$html, $script] = $this->page($workshop, $one, $params);
            $this->assertStringContainsString('data-state="assess"', $html);
            $this->assertTrue($script);
        }
    }

    /**
     * A theme finds the state on the panel, and each text by the name of its part.
     */
    public function test_a_theme_finds_the_parts(): void {
        $workshop = $this->create_live_workshop(['assessmentend' => time() + 3600]);
        [$one, $two] = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, [$one, $two]);
        [$html] = $this->page($workshop, $one);
        $panel = new panel(new participant($workshop, $one->id));
        $texts = $panel->export_for_template(new \core_renderer(new \moodle_page(), RENDERER_TARGET_GENERAL));

        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($document);
        foreach (['saved', 'label', 'title', 'description'] as $part) {
            $this->assertNotSame('', $texts[$part], $part);
            $found = $xpath->query(
                '//*[@data-region="workshopallocation_live-panel"][@data-state="assess"]//*[@data-region="' . $part . '"]'
            );
            $this->assertCount(1, $found, $part);
            $this->assertSame($texts[$part], trim($found->item(0)->textContent), $part);
        }
    }

    /**
     * Titles are text, whatever their author wrote.
     */
    public function test_titles_are_escaped_once(): void {
        global $DB;

        $workshop = $this->create_live_workshop();
        [$one, $two] = $this->create_students($workshop, 2);
        $this->submit_in_turn($workshop, [$one, $two]);
        $DB->set_field('workshop_submissions', 'title', 'Fish & chips < 3 <script>alert(1)</script>', ['authorid' => $two->id]);
        [$html] = $this->page($workshop, $one);
        $this->assertStringContainsString('Fish &amp; chips &lt; 3', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    /**
     * Nobody else sees the panel, and no other page has it.
     */
    public function test_pages_without_the_panel(): void {
        $workshop = $this->create_live_workshop();
        [$one, $two] = $students = $this->create_students($workshop, 2);
        $id = $this->submit($workshop, $one);
        $this->submit_in_turn($workshop, [$two]);
        $this->assertNotSame('', $this->page($workshop, $one, ['id' => $id])[0]);

        // A reviewer looks at the submission of somebody else.
        $this->assertSame(['', false], $this->page($workshop, $two, ['id' => $id]));
        $this->assertSame(['', false], $this->page($workshop, $one, ['id' => $id, 'edit' => 1]));
        $this->assertSame(['', false], $this->page($workshop, $one, ['id' => $id], 'mod-workshop-view'));
        $teacher = $this->getDataGenerator()->create_and_enrol($workshop->course, 'editingteacher');
        $this->assertSame(['', false], $this->page($workshop, $teacher, ['id' => $id]));
        $this->assertSame(['', false], $this->page($workshop, $teacher));

        $disabled = $this->create_live_workshop([], ['enabled' => 0]);
        $student = $this->create_students($disabled, 1)[0];
        $id = $this->submit($disabled, $student);
        $this->assertSame(['', false], $this->page($disabled, $student, ['id' => $id]));
    }
}
