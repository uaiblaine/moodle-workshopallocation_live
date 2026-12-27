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

use workshopallocation_live\local\participant;

/**
 * The panel that tells a participant what to do after submitting.
 *
 * All its texts are plain. The template escapes them.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class panel implements \renderable, \templatable {
    /** @var string The state of a page that is looking for something to assess. */
    public const SEARCHING = 'searching';

    /**
     * Prepares the panel.
     *
     * @param participant $participant The participant.
     * @param bool $searching Whether an allocation is about to run for the participant.
     */
    public function __construct(
        /** @var participant The participant. */
        private participant $participant,
        /** @var bool Whether an allocation is about to run for the participant. */
        private bool $searching = false,
    ) {
    }

    /**
     * Returns the state shown.
     *
     * @return string A constant of participant, or SEARCHING.
     */
    public function state(): string {
        return $this->searching && $this->participant->state === participant::WAITING
            ? self::SEARCHING
            : $this->participant->state;
    }

    /**
     * Returns the title: the task, or the fact.
     *
     * @return string
     */
    public function title(): string {
        return match ($this->state()) {
            self::SEARCHING => get_string('titlesearching', 'workshopallocation_live'),
            participant::WAITING => get_string('titlewaiting', 'workshopallocation_live'),
            participant::ASSESS => get_string('titleassess', 'workshopallocation_live', $this->work()),
            participant::EXAMPLES => get_string('titleexamples', 'workshopallocation_live'),
            participant::NOT_OPEN => get_string(
                'titlenotopen',
                'workshopallocation_live',
                userdate($this->participant->workshop->assessmentstart)
            ),
            participant::OUTSIDE => get_string('titleoutside', 'workshopallocation_live'),
            participant::CLOSED => get_string('titleclosed', 'workshopallocation_live'),
            default => '',
        };
    }

    /**
     * Returns the sentences under the title.
     *
     * @return string
     */
    public function description(): string {
        $deadline = $this->participant->workshop->assessmentend;
        $sentences = [];
        switch ($this->state()) {
            case self::SEARCHING:
                $sentences[] = get_string('textsearching', 'workshopallocation_live');
                break;
            case participant::WAITING:
                $sentences[] = get_string('textwaiting', 'workshopallocation_live');
                break;
            case participant::OUTSIDE:
                $sentences[] = get_string('textoutside', 'workshopallocation_live');
                break;
            case participant::CLOSED:
                $sentences[] = get_string('textclosed', 'workshopallocation_live', userdate($deadline));
                break;
            case participant::NOT_OPEN:
                $sentences[] = get_string('textnotopen', 'workshopallocation_live', $this->work());
                break;
        }
        if (in_array($this->state(), [participant::ASSESS, participant::EXAMPLES, participant::NOT_OPEN], true)) {
            if ($deadline) {
                $sentences[] = get_string('textdeadline', 'workshopallocation_live', userdate($deadline));
            }
            if (count($this->participant->pending) > 1) {
                $sentences[] = get_string('textpending', 'workshopallocation_live', count($this->participant->pending));
            }
            if ($this->participant->missing) {
                $sentences[] = get_string('textmissing', 'workshopallocation_live', $this->participant->missing);
            }
        }
        return implode(' ', $sentences);
    }

    /**
     * Returns the page where the participant goes on.
     *
     * @return \moodle_url
     */
    public function url(): \moodle_url {
        return $this->state() === participant::ASSESS
            ? $this->participant->workshop->assess_url(array_key_first($this->participant->pending))
            : $this->participant->workshop->view_url();
    }

    /**
     * Exports the panel for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $state = $this->state();
        $button = match ($state) {
            participant::ASSESS => get_string('assessnow', 'workshopallocation_live'),
            participant::EXAMPLES => get_string('assessexamples', 'workshopallocation_live'),
            default => '',
        };
        return [
            'state' => $state,
            'searching' => $state === self::SEARCHING,
            'saved' => get_string('saved', 'workshopallocation_live', userdate($this->participant->timesaved)),
            'label' => match (true) {
                $button !== '' => get_string('labelnow', 'workshopallocation_live'),
                $state === self::SEARCHING => get_string('labelwait', 'workshopallocation_live'),
                default => get_string('labelfornow', 'workshopallocation_live'),
            },
            'title' => $this->title(),
            'description' => $this->description(),
            'url' => $this->url()->out(false),
            'button' => $button,
        ];
    }

    /**
     * Returns the title of the submission to assess first, plain.
     *
     * @return string
     */
    private function work(): string {
        $title = $this->participant->pending[array_key_first($this->participant->pending)];
        return format_string($title, true, ['context' => $this->participant->workshop->context, 'escape' => false]);
    }
}
