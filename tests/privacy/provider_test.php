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

namespace workshopallocation_live\privacy;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the privacy provider.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends \advanced_testcase {
    /**
     * The plugin answers the privacy API and says why it stores nothing personal.
     */
    public function test_provider_is_compliant(): void {
        $this->assertTrue((new \core_privacy\manager())->component_is_compliant('workshopallocation_live'));
        $this->assertTrue(get_string_manager()->string_exists(provider::get_reason(), 'workshopallocation_live'));
    }

    /**
     * No column of the plugin's table names a user, which is what the null provider promises.
     */
    public function test_table_names_no_user(): void {
        global $DB;

        $columns = array_keys($DB->get_columns('workshopallocation_live'));
        $this->assertContains('workshopid', $columns);
        $this->assertSame([], preg_grep('/user|author|reviewer/', $columns));
    }
}
