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

/**
 * Event observers.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2023 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// They are called once the transaction of the change is committed ("internal" is false), so that the task never
// runs before the change can be seen.
$observers = [
    [
        'eventname' => '\mod_workshop\event\assessable_uploaded',
        'callback' => '\workshopallocation_live\observer::assessable_uploaded',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_workshop\event\submission_deleted',
        'callback' => '\workshopallocation_live\observer::submission_deleted',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_workshop\event\phase_switched',
        'callback' => '\workshopallocation_live\observer::phase_switched',
        'internal' => false,
    ],
    [
        'eventname' => '\mod_workshop\event\phase_automatically_switched',
        'callback' => '\workshopallocation_live\observer::phase_switched',
        'internal' => false,
    ],
];
