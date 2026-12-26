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

namespace workshopallocation_live\fixtures;

use core\lock\lock;

/**
 * A lock factory whose answer each test chooses, for $CFG->lock_factory.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class test_lock_factory implements \core\lock\lock_factory {
    /** @var \Closure|null Receives the resource, the timeout and the lifetime of each lock of the plugin; false refuses it. */
    public static ?\Closure $answer = null;

    /** @var array The plugin's locks held now, by resource. */
    public static array $held = [];

    /** @var string The namespace of the locks. */
    private string $type;

    /**
     * Creates the factory.
     *
     * @param string $type The namespace of the locks.
     */
    public function __construct($type) {
        $this->type = $type;
    }

    #[\Override]
    public function supports_timeout() {
        return true;
    }

    #[\Override]
    public function supports_auto_release() {
        return true;
    }

    #[\Override]
    public function is_available() {
        return true;
    }

    #[\Override]
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        if ($this->type === 'workshopallocation_live') {
            if (self::$answer && (self::$answer)($resource, $timeout, $maxlifetime) === false) {
                return false;
            }
            self::$held[$resource] = true;
        }
        return new lock($resource, $this);
    }

    #[\Override]
    public function release_lock(lock $lock) {
        unset(self::$held[$lock->get_key()]);
        return true;
    }
}
