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

namespace workshopallocation_live\task;

use workshopallocation_live\local\live_allocation;
use workshopallocation_live\local\participant;
use workshopallocation_live\output\panel;

/**
 * Tells participants that they have something to assess.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_reviewers extends \core\task\adhoc_task {
    /** @var int How many people one task notifies. */
    private const CHUNK = 100;

    /**
     * Queues the notifications of an allocation, one for each person whatever they received.
     *
     * @param int $workshopid The workshop instance id.
     * @param array $reviewerids The user ids, with repetitions.
     */
    public static function queue(int $workshopid, array $reviewerids): void {
        foreach (array_chunk(array_values(array_unique($reviewerids)), self::CHUNK) as $chunk) {
            $task = new self();
            $task->set_custom_data(['workshopid' => $workshopid, 'reviewerids' => $chunk]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('tasknotifyreviewers', 'workshopallocation_live');
    }

    /**
     * Sends the notifications.
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        if (!$DB->record_exists('workshop', ['id' => $data->workshopid])) {
            return;
        }
        $workshop = live_allocation::load($data->workshopid);
        $reviewerids = array_diff($data->reviewerids, $this->told_by_a_later_task($data->workshopid));
        if (!$reviewerids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($reviewerids);
        $users = $DB->get_records_select('user', "id $insql AND deleted = 0 AND suspended = 0", $params);
        foreach ($users as $user) {
            // One person who cannot be told must not make the task run again for the others.
            try {
                $this->notify($workshop, $user);
            } catch (\Throwable $e) {
                mtrace("User $user->id: " . $e->getMessage());
            }
        }
        \core\cron::setup_user();
    }

    /**
     * Lists the people that a later task of the same workshop is going to notify.
     *
     * A notification says what there is to assess when it is sent. With two allocations before cron runs, both
     * would say the same.
     *
     * @param int $workshopid The workshop instance id.
     * @return array User ids.
     */
    private function told_by_a_later_task(int $workshopid): array {
        global $DB;

        $later = $DB->get_fieldset_select(
            'task_adhoc',
            'customdata',
            'classname = :classname AND id > :id AND attemptsavailable > 0 AND ' . $DB->sql_like('customdata', ':workshop'),
            [
                'classname' => '\\' . self::class,
                'id' => (int) $this->get_id(),
                'workshop' => '{"workshopid":' . $workshopid . ',%',
            ]
        );
        return array_merge([], ...array_map(fn($data) => json_decode($data)->reviewerids, $later));
    }

    /**
     * Notifies one person, in their language, if there is still something to assess.
     *
     * @param \workshop $workshop The workshop.
     * @param \stdClass $user The user record.
     */
    private function notify(\workshop $workshop, \stdClass $user): void {
        // An access restriction of another plugin may look at the current user instead of the one it is asked about.
        \core\cron::setup_user($user, $workshop->course);
        if (
            !is_enrolled($workshop->context, $user, '', true)
            || !\core_availability\info_module::is_user_visible($workshop->cm->id, $user->id, false)
        ) {
            return;
        }
        // Core's answer about the activity leaves the course out.
        if (
            !$workshop->course->visible
            && !has_capability('moodle/course:viewhiddencourses', $workshop->context->get_course_context(), $user)
        ) {
            return;
        }
        $participant = new participant($workshop, $user->id);
        if (!$participant->pending || in_array($participant->state, [participant::NOTHING, participant::CLOSED], true)) {
            return;
        }

        $panel = new panel($participant);
        $activity = format_string($workshop->name, true, ['context' => $workshop->context, 'escape' => false]);
        $title = count($participant->pending) > 1
            ? get_string('notifytitles', 'workshopallocation_live', count($participant->pending))
            : $panel->title();

        $message = new \core\message\message();
        $message->component = 'workshopallocation_live';
        $message->name = 'allocated';
        $message->notification = 1;
        $message->courseid = $workshop->course->id;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string('notifysubject', 'workshopallocation_live', ['title' => $title, 'activity' => $activity]);
        $message->fullmessage = trim("$message->subject\n\n" . $panel->description());
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->contexturl = $panel->url()->out(false);
        $message->contexturlname = $activity;
        message_send($message);
    }
}
