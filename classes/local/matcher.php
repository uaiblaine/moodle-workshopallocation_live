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

use workshop_random_allocator_setting;

/**
 * Decides who assesses whom.
 *
 * The rules are those of core's random allocation: whoever has the least gets first, at random among equals, and
 * the group mode of the workshop is respected. The difference is that only the people who still need something are
 * looked at, so one more submission costs little in a class of thousands.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matcher {
    /** @var array The new allocations, each a pair of reviewer id and author id. */
    private array $new = [];

    /**
     * Prepares a match.
     *
     * @param roster $roster The participants and the current allocations.
     * @param workshop_random_allocator_setting $settings The number of reviews and how to count it.
     * @param bool $atleastone Whether each participant who submitted gets something to assess, even when every
     *        submission has its reviewers.
     */
    public function __construct(
        /** @var roster The participants and the current allocations. */
        private roster $roster,
        /** @var workshop_random_allocator_setting The number of reviews and how to count it. */
        private workshop_random_allocator_setting $settings,
        /** @var bool Whether each participant who submitted gets something to assess. */
        private bool $atleastone,
    ) {
    }

    /**
     * Tells whether somebody who submitted may be missing an allocation, before their rights are read.
     *
     * @return bool
     */
    public function is_somebody_waiting(): bool {
        foreach (array_keys($this->roster->submissions) as $userid) {
            if ($this->is_short($userid, $this->settings->numofreviews) || $this->lacks_work($userid)) {
                return true;
            }
            if ($this->settings->addselfassessment && !isset($this->roster->selfassessing[$userid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Allocates what is missing.
     *
     * @return array The new allocations, each a pair of reviewer id and author id.
     */
    public function match(): array {
        $this->new = [];
        $this->share_reviews();
        if ($this->atleastone) {
            $this->give_everyone_work();
        }
        if ($this->settings->addselfassessment) {
            foreach (array_keys(array_intersect_key($this->roster->authors, $this->roster->reviewers)) as $userid) {
                if (!isset($this->roster->selfassessing[$userid]) && $this->roster->can_open($userid)) {
                    $this->new[] = [$userid, $userid];
                }
            }
        }
        return $this->new;
    }

    /**
     * Tells whether the reviews are counted per reviewer, not per submission.
     *
     * @return bool
     */
    private function counts_per_reviewer(): bool {
        return $this->settings->numper === workshop_random_allocator_setting::NUMPER_REVIEWER;
    }

    /**
     * Tells whether a participant, or their submission, has fewer reviews than a number.
     *
     * @param int $userid The user id.
     * @param int $number The number of reviews.
     * @return bool
     */
    private function is_short(int $userid, int $number): bool {
        $has = $this->counts_per_reviewer() ? $this->roster->assesses($userid) : $this->roster->reviewers_of($userid);
        return $has < $number;
    }

    /**
     * Tells whether a participant has nothing to assess and should.
     *
     * @param int $userid The user id.
     * @return bool
     */
    private function lacks_work(int $userid): bool {
        return $this->atleastone && $this->settings->numofreviews > 0 && !$this->roster->assesses($userid);
    }

    /**
     * Gives each submission its reviewers, or each reviewer their submissions.
     *
     * One round per review, so that everybody has the first one before anybody has the second.
     */
    private function share_reviews(): void {
        $perreviewer = $this->counts_per_reviewer();
        $seekers = array_keys($perreviewer ? $this->roster->reviewers : $this->roster->authors);
        $seekers = array_filter(
            $seekers,
            fn($userid) => $this->is_short($userid, $this->settings->numofreviews)
                && (!$perreviewer || $this->roster->can_open($userid))
        );
        if (!$seekers) {
            return;
        }
        $pool = $this->pool(!$perreviewer);
        shuffle($seekers);
        for ($round = 1; $round <= $this->settings->numofreviews && $seekers; $round++) {
            foreach ($seekers as $key => $userid) {
                if ($this->is_short($userid, $round) && !$this->pair($pool, $userid, $perreviewer)) {
                    unset($seekers[$key]);
                }
            }
        }
    }

    /**
     * Gives a submission to each participant who has none to assess.
     */
    private function give_everyone_work(): void {
        $idle = array_filter(
            array_keys($this->roster->reviewers),
            fn($userid) => $this->lacks_work($userid) && $this->roster->can_open($userid)
        );
        if (!$idle) {
            return;
        }
        $pool = $this->pool(false);
        foreach ($idle as $userid) {
            $this->pair($pool, $userid, true);
        }
    }

    /**
     * Builds the pool to pick from.
     *
     * @param bool $reviewers True for the reviewers, false for the authors.
     * @return pool
     */
    private function pool(bool $reviewers): pool {
        $load = [];
        foreach (array_keys($reviewers ? $this->roster->reviewers : $this->roster->authors) as $userid) {
            $load[$userid] = $reviewers ? $this->roster->assesses($userid) : $this->roster->reviewers_of($userid);
        }
        return new pool($load, $this->roster->groupsof);
    }

    /**
     * Pairs one person with somebody of the pool.
     *
     * @param pool $pool The pool.
     * @param int $userid The person.
     * @param bool $isreviewer Whether the person is the reviewer of the pair, and not the author.
     * @return bool False when nobody is left for this person.
     */
    private function pair(pool $pool, int $userid, bool $isreviewer): bool {
        $excluded = ($isreviewer ? $this->roster->assessing[$userid] ?? [] : $this->roster->assessedby[$userid] ?? []);
        $excluded[$userid] = true;

        $picked = null;
        foreach ($this->groups_to_search($pool, $userid) as $groups) {
            $picked = $pool->pick($groups, $excluded);
            while ($picked !== null && !$isreviewer && !$this->roster->can_open($picked)) {
                $pool->remove($picked);
                $picked = $pool->pick($groups, $excluded);
            }
            if ($picked !== null) {
                break;
            }
        }
        if ($picked === null) {
            return false;
        }
        $pair = $isreviewer ? [$userid, $picked] : [$picked, $userid];
        $this->roster->add(...$pair);
        $this->new[] = $pair;
        return true;
    }

    /**
     * Lists where to look for a match, in order.
     *
     * @param pool $pool The pool.
     * @param int $userid The person to match.
     * @return array Lists of group ids. The next list is used only when the one before has nobody.
     */
    private function groups_to_search(pool $pool, int $userid): array {
        if ($this->roster->groupsof === null) {
            return [[0]];
        }
        $own = $this->roster->groupsof[$userid] ?? [];
        if ($this->roster->group_mode() == SEPARATEGROUPS || !$own) {
            return [$own];
        }
        $groups = $pool->groups_by_load();
        if ($this->settings->excludesamegroup) {
            $groups = array_diff($groups, $own);
        }
        return array_map(fn($group) => [$group], $groups);
    }
}
