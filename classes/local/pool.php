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

namespace workshopallocation_live\local;

/**
 * People to pick from, those with the lowest load first and at random among equals.
 *
 * One person may be in several groups. A pick has to cost the same whatever the size of the class, so each group
 * keeps stacks of ids by load, and an entry left behind by a change of load is dropped when it comes up.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pool {
    /** @var array Load of each person, by id. */
    private array $load = [];

    /** @var array The groups of each person, by id. */
    private array $groupsof = [];

    /** @var array Stacks of ids, by group id and load. */
    private array $stacks = [];

    /** @var array Number of people, by group id. */
    private array $size = [];

    /** @var array Sum of the loads, by group id. */
    private array $total = [];

    /**
     * Fills the pool.
     *
     * @param array $load The load of each person, by id.
     * @param array|null $groupsof The group ids of each person, by id. Null puts everybody in group 0.
     */
    public function __construct(array $load, ?array $groupsof = null) {
        $ids = array_keys($load);
        shuffle($ids);
        foreach ($ids as $id) {
            $this->load[$id] = $load[$id];
            $this->groupsof[$id] = $groupsof === null ? [0] : ($groupsof[$id] ?? []);
            foreach ($this->groupsof[$id] as $group) {
                $this->stacks[$group][$load[$id]][] = $id;
                $this->size[$group] = ($this->size[$group] ?? 0) + 1;
                $this->total[$group] = ($this->total[$group] ?? 0) + $load[$id];
            }
        }
    }

    /**
     * Lists the groups that have somebody, the least loaded on average first.
     *
     * @return array Group ids.
     */
    public function groups_by_load(): array {
        $average = [];
        foreach ($this->size as $group => $size) {
            $average[$group] = $this->total[$group] / $size;
        }
        asort($average);
        return array_keys($average);
    }

    /**
     * Picks the least loaded person of some groups and adds one to their load.
     *
     * @param array $groups Group ids.
     * @param array $excluded People who cannot be picked, as keys.
     * @return int|null The id, null when nobody is left.
     */
    public function pick(array $groups, array $excluded): ?int {
        $best = null;
        foreach ($groups as $group) {
            $candidate = $this->lowest($group, $excluded);
            if ($candidate !== null && ($best === null || $this->load[$candidate] < $this->load[$best])) {
                $best = $candidate;
            }
        }
        if ($best === null) {
            return null;
        }
        $this->load[$best]++;
        foreach ($this->groupsof[$best] as $group) {
            $this->stacks[$group][$this->load[$best]][] = $best;
            $this->total[$group]++;
        }
        return $best;
    }

    /**
     * Takes somebody out, so that nobody finds them again.
     *
     * @param int $id The person.
     */
    public function remove(int $id): void {
        foreach ($this->groupsof[$id] as $group) {
            $this->total[$group] -= $this->load[$id];
            if (--$this->size[$group] === 0) {
                unset($this->size[$group]);
            }
        }
        unset($this->load[$id]);
    }

    /**
     * Finds the least loaded person of a group.
     *
     * @param int $group The group id.
     * @param array $excluded People who cannot be picked, as keys.
     * @return int|null The id, null when nobody is left.
     */
    private function lowest(int $group, array $excluded): ?int {
        if (!isset($this->stacks[$group])) {
            return null;
        }
        ksort($this->stacks[$group]);
        foreach (array_keys($this->stacks[$group]) as $load) {
            $aside = [];
            $found = null;
            while ($found === null && $this->stacks[$group][$load]) {
                $id = array_pop($this->stacks[$group][$load]);
                if (($this->load[$id] ?? null) !== $load) {
                    continue;
                }
                $aside[] = $id;
                if (!isset($excluded[$id])) {
                    $found = $id;
                }
            }
            array_push($this->stacks[$group][$load], ...$aside);
            if (!$this->stacks[$group][$load]) {
                unset($this->stacks[$group][$load]);
            }
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }
}
