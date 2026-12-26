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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/live/lib.php');
require_once(__DIR__ . '/fixtures/live_workshop.php');

/**
 * Tests the settings page of the allocator.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\workshop_live_allocator::class)]
#[CoversClass(configuration::class)]
#[CoversClass(settings_form::class)]
final class lib_test extends \advanced_testcase {
    use live_workshop;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Opens the allocation page, posting the form when there is data.
     *
     * @param \workshop $workshop The workshop.
     * @param array|null $post The fields a browser posts, null to only open the page.
     * @return array The result of init() and the HTML of ui().
     */
    private function open_page(\workshop $workshop, ?array $post = null): array {
        global $PAGE;

        $PAGE = new \moodle_page();
        $PAGE->set_url($workshop->allocation_url('live'));
        $PAGE->set_cm($workshop->cm, $workshop->course);
        if ($post !== null) {
            settings_form::mock_submit($post);
        }
        $allocator = $workshop->allocator_instance('live');
        $this->assertInstanceOf(\workshop_live_allocator::class, $allocator);
        $result = $allocator->init();
        $_POST = [];
        return [$result, $allocator->ui()];
    }

    /**
     * Reads the row of a workshop.
     *
     * @param \workshop $workshop The workshop.
     * @return array|null The field enabled and the decoded settings, null when there is no row.
     */
    private function stored(\workshop $workshop): ?array {
        global $DB;

        $record = $DB->get_record(configuration::TABLE, ['workshopid' => $workshop->id]);
        return $record ? [(int) $record->enabled, json_decode($record->settings, true)] : null;
    }

    /**
     * The form stores its values, updates them and shows them again.
     */
    public function test_settings_are_saved_and_shown(): void {
        global $DB;

        $workshop = $this->create_live_workshop(['groupmode' => VISIBLEGROUPS, 'useselfassessment' => 1]);
        $DB->delete_records(configuration::TABLE);

        [$result, $html] = $this->open_page($workshop);
        $this->assertSame(\workshop_allocation_result::STATUS_VOID, $result->get_status());
        $this->assertNull($this->stored($workshop));
        $form = new \DOMXPath($this->parse($html));
        $this->assertCount(1, $form->query("//select[@name='numper']/option[@value='2'][@selected]"));
        $this->assertCount(1, $form->query("//input[@type='checkbox'][@name='atleastone'][@checked]"));
        $this->assertCount(0, $form->query("//input[@type='checkbox'][@name='enabled'][@checked]"));

        [$result] = $this->open_page($workshop, [
            'enabled' => 1,
            'numofreviews' => 4,
            'numper' => \workshop_random_allocator_setting::NUMPER_REVIEWER,
            'excludesamegroup' => 1,
            'addselfassessment' => 1,
        ]);
        // Counting per reviewer already gives everyone something to assess.
        $this->assertSame(\workshop_allocation_result::STATUS_CONFIGURED, $result->get_status());
        $this->assertSame(get_string('resultenabled', 'workshopallocation_live'), $result->get_message());
        $settings = [
            'numofreviews' => 4, 'numper' => 2, 'excludesamegroup' => true, 'addselfassessment' => true, 'atleastone' => true,
        ];
        $this->assertSame([1, $settings], $this->stored($workshop));

        [, $html] = $this->open_page($workshop);
        $form = new \DOMXPath($this->parse($html));
        foreach (['enabled', 'excludesamegroup', 'addselfassessment'] as $name) {
            $this->assertCount(1, $form->query("//input[@type='checkbox'][@name='$name'][@checked]"), $name);
        }
        $this->assertCount(1, $form->query("//select[@name='numofreviews']/option[@value='4'][@selected]"));
        $this->assertCount(1, $form->query("//select[@name='numper']/option[@value='2'][@selected]"));

        [$result] = $this->open_page($workshop, ['numofreviews' => 1, 'numper' => 1]);
        $this->assertSame(get_string('resultdisabled', 'workshopallocation_live'), $result->get_message());
        $settings = [
            'numofreviews' => 1, 'numper' => 1, 'excludesamegroup' => false, 'addselfassessment' => false, 'atleastone' => false,
        ];
        $this->assertSame([0, $settings], $this->stored($workshop));
        $this->assertSame(1, $DB->count_records(configuration::TABLE));
    }

    /**
     * The option about groups is stored only from a form that offers it.
     *
     * @param int $groupmode The group mode of the workshop.
     * @param bool $stored What is stored when the option is posted.
     */
    #[DataProvider('group_modes_provider')]
    public function test_the_option_about_groups_is_stored_only_when_offered(int $groupmode, bool $stored): void {
        $workshop = $this->create_live_workshop(['groupmode' => $groupmode]);
        $this->open_page($workshop, ['enabled' => 1, 'numofreviews' => 1, 'numper' => 2, 'excludesamegroup' => 1]);
        $this->assertSame($stored, $this->stored($workshop)[1]['excludesamegroup']);
    }

    /**
     * Data for {@see self::test_the_option_about_groups_is_stored_only_when_offered()}.
     *
     * @return array
     */
    public static function group_modes_provider(): array {
        return [
            'no groups' => [NOGROUPS, false],
            'separate groups' => [SEPARATEGROUPS, false],
            'visible groups' => [VISIBLEGROUPS, true],
        ];
    }

    /**
     * A number of reviews the menu does not offer is refused, and the stored settings stay.
     */
    public function test_number_outside_the_menu_is_refused(): void {
        $workshop = $this->create_live_workshop();
        $before = $this->stored($workshop);
        foreach ([['numofreviews' => 1000, 'numper' => 1], ['numofreviews' => 3, 'numper' => 9]] as $post) {
            [$result, $html] = $this->open_page($workshop, $post + ['enabled' => 1]);
            $this->assertSame(\workshop_allocation_result::STATUS_VOID, $result->get_status());
            $this->assertStringContainsString(get_string('invalidnum', 'error'), $html);
            $this->assertSame($before, $this->stored($workshop));
        }

        [$result] = $this->open_page($workshop, ['enabled' => 1, 'numofreviews' => 3, 'numper' => 1]);
        $this->assertSame(\workshop_allocation_result::STATUS_CONFIGURED, $result->get_status());
        $this->assertSame(3, $this->stored($workshop)[1]['numofreviews']);
    }

    /**
     * Without late submissions the page says what to change, and a posted form stores nothing.
     */
    public function test_late_submissions_disabled(): void {
        $workshop = $this->create_live_workshop(['latesubmissions' => 0]);
        $before = $this->stored($workshop);

        [$result, $html] = $this->open_page($workshop, ['enabled' => 1, 'numofreviews' => 5, 'numper' => 1]);
        $this->assertSame(\workshop_allocation_result::STATUS_VOID, $result->get_status());
        $this->assertSame($before, $this->stored($workshop));
        $this->assertStringContainsString(get_string('latesubmissions', 'workshop'), $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('/course/modedit.php?update=' . $workshop->cm->id, $html);

        // A non-editing teacher may allocate but not change the workshop.
        $teacher = $this->getDataGenerator()->create_and_enrol($workshop->course, 'teacher');
        $this->setUser($teacher);
        $this->assertTrue(has_capability('mod/workshop:allocate', $workshop->context));
        [, $html] = $this->open_page($workshop);
        $this->assertStringContainsString(get_string('latesubmissions', 'workshop'), $html);
        $this->assertStringNotContainsString('/course/modedit.php', $html);
    }

    /**
     * Deleting a workshop deletes its settings and no others.
     */
    public function test_deleting_a_workshop_deletes_its_settings(): void {
        $deleted = $this->create_live_workshop();
        $kept = $this->create_live_workshop();
        $this->assertNotNull($this->stored($deleted));

        \core_courseformat\formatactions::cm($deleted->course)->delete($deleted->cm->id);
        $this->assertNull($this->stored($deleted));
        $this->assertNotNull($this->stored($kept));
    }

    /**
     * Parses a fragment of HTML.
     *
     * @param string $html The fragment.
     * @return \DOMDocument
     */
    private function parse(string $html): \DOMDocument {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
        return $document;
    }
}
