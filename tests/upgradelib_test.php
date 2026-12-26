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

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use workshopallocation_live\fixtures\live_workshop;
use workshopallocation_live\local\configuration;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/random/lib.php');
require_once($CFG->dirroot . '/mod/workshop/allocation/live/db/upgradelib.php');
require_once(__DIR__ . '/fixtures/live_workshop.php');

/**
 * Tests the functions of the upgrade steps.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('workshopallocation_live_count_per_reviewer')]
final class upgradelib_test extends \advanced_testcase {
    use live_workshop;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    /**
     * Only the settings of the original plugin that count per submission change, and nothing else in them.
     *
     * @param string|null $before The stored settings.
     * @param string|null $after The settings expected.
     */
    #[DataProvider('settings_provider')]
    public function test_which_settings_change(?string $before, ?string $after): void {
        global $DB;

        $id = $DB->insert_record('workshopallocation_live', ['workshopid' => 1, 'enabled' => 0, 'settings' => $before]);
        $this->assertSame($before === $after ? 0 : 1, workshopallocation_live_count_per_reviewer());
        $record = $DB->get_record('workshopallocation_live', ['id' => $id]);
        $this->assertSame($after, $record->settings);
        $this->assertEquals(0, $record->enabled);

        // A second run finds nothing to do.
        $this->assertSame(0, workshopallocation_live_count_per_reviewer());
    }

    /**
     * Data for {@see self::test_which_settings_change()}.
     *
     * @return array
     */
    public static function settings_provider(): array {
        $original = '{"numofreviews":3,"numper":%d,"excludesamegroup":true,"addselfassessment":false}';
        $saved = '{"numofreviews":3,"numper":1,"excludesamegroup":true,"addselfassessment":false,"atleastone":%s}';
        return [
            'original, per submission' => [
                sprintf($original, 1),
                '{"numofreviews":3,"numper":2,"excludesamegroup":true,"addselfassessment":false,"atleastone":true}',
            ],
            'original, per reviewer' => [sprintf($original, 2), sprintf($original, 2)],
            'saved since then, with the option' => [sprintf($saved, 'true'), sprintf($saved, 'true')],
            'saved since then, without the option' => [sprintf($saved, 'false'), sprintf($saved, 'false')],
            'never stored' => [null, null],
            'not JSON' => ['x', 'x'],
        ];
    }

    /**
     * After the change whoever has nothing gets one, what was allocated stays, and newcomers get exactly one.
     */
    public function test_a_workshop_in_use(): void {
        global $DB;

        $workshop = $this->create_live_workshop([], ['numper' => 1]);
        $students = $this->create_students($workshop, 8);
        $this->submit_in_turn($workshop, array_slice($students, 0, 5));
        [$before] = $this->loads($workshop, $students);
        $this->assertSame([0, 2], [min(array_slice($before, 0, 5)), max($before)]);
        $kept = $this->allocations($workshop);

        $settings = json_decode($DB->get_field(configuration::TABLE, 'settings', ['workshopid' => $workshop->id]));
        unset($settings->atleastone);
        $DB->set_field(configuration::TABLE, 'settings', json_encode($settings), ['workshopid' => $workshop->id]);
        $this->assertSame(1, workshopallocation_live_count_per_reviewer());

        $this->submit_in_turn($workshop, array_slice($students, 5));
        [$after] = $this->loads($workshop, $students);
        $this->assertSame(array_map(fn($number) => max(1, $number), $before), $after);
        $this->assertSame([], array_diff($kept, $this->allocations($workshop)));
    }
}
