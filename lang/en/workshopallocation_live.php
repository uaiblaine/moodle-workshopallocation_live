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
 * English strings.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2025 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['assessexamples'] = 'See the examples';
$string['assessnow'] = 'Assess now';
$string['atleastone'] = 'Give everyone something to assess';
$string['atleastoneinfo'] = 'Each participant who submits receives at least one submission to assess, even when every submission already has its reviewers';
$string['enabled'] = 'Enable live allocation';
$string['enabled_help'] = 'Gives the participants submissions to assess as they submit their own, with no need to wait for a teacher.

* Only participants who have already submitted receive something to assess.
* The first one to submit receives it when the second one submits. Everybody who receives a submission is notified.
* The allocation also runs when you save this page, when the assessment phase starts, when a submission is deleted and, until the course ends, every 15 minutes.
* If you remove an allocation by hand, the next run may give the same submission to the same participant again.
* Assessments already allocated are kept. Nothing is allocated after the assessment deadline.

**When to use each "Number of reviews" option:**

* **per reviewer**: when every participant must assess the same number of submissions. The last submissions may stay without a reviewer.
* **per submission**: when every submission must reach that number of reviewers. Some participants assess more than others.

**Example:** with 1 review per reviewer, the third participant to submit receives one of the two earlier submissions at once. Their own is assessed by the fourth one.

Before you close the assessment phase, check the last submissions and complete them with "Manual allocation".';
$string['enabledinfo'] = 'Allocate submissions as they arrive during the assessment phase';
$string['labelfornow'] = 'For now';
$string['labelnow'] = 'What to do now';
$string['labelwait'] = 'Please wait';
$string['latesubmissionsdisabled'] = 'Live allocation works during the assessment phase, when only late submissions are accepted. To use it, enable "{$a}" in the workshop settings.';
$string['messageprovider:allocated'] = 'You received a submission to assess';
$string['notifysubject'] = '{$a->title}: {$a->activity}';
$string['notifytitles'] = 'You have {$a} submissions to assess';
$string['overview'] = 'Current situation';
$string['overviewfine'] = 'Participants who have submitted: {$a}. All of them have something to assess, and every submission has a reviewer.';
$string['overviewhint'] = 'Live allocation serves whoever is waiting as new submissions arrive. To change something now, use';
$string['overviewidle'] = 'Participants with nothing to assess: {$a}';
$string['overviewmore'] = 'and {$a} more';
$string['overviewoverloaded'] = 'Participants with more submissions than configured: {$a}';
$string['overviewunreviewed'] = 'Submissions without a reviewer: {$a}';
$string['pluginname'] = 'Live allocation';
$string['privacy:metadata'] = 'The live allocation method stores only the settings of each workshop. The allocations it makes are stored by the workshop activity.';
$string['resultdisabled'] = 'Live allocation disabled';
$string['resultenabled'] = 'Live allocation enabled';
$string['saved'] = 'Your work was saved on {$a}';
$string['taskallocate'] = 'Allocate the submissions of a workshop';
$string['taskcheckwaiting'] = 'Look for participants waiting for something to assess';
$string['tasknotifyreviewers'] = 'Notify participants who received a submission to assess';
$string['textclosed'] = 'The deadline was {$a}. Your work is saved.';
$string['textdeadline'] = 'Deadline: {$a}.';
$string['textmissing'] = 'Number of submissions still to come: {$a}. We will notify you when they arrive.';
$string['textnotopen'] = 'There is already a submission for you: “{$a}”.';
$string['textoutside'] = 'Submissions are exchanged inside the groups of this activity. Once your teacher adds you to one, we will tell you when there is a submission for you to assess. Your work is saved.';
$string['textpending'] = 'You have {$a} submissions to assess in all.';
$string['textsearching'] = 'This takes a few seconds. If you leave this page, the search goes on and we will notify you when there is something for you.';
$string['textslow'] = 'Your work is saved and the search goes on. We will notify you when there is something for you.';
$string['textwaiting'] = 'You do not have to wait on this page. We will notify you when one arrives.';
$string['titleassess'] = 'Assess “{$a}”';
$string['titleclosed'] = 'The time to assess is over';
$string['titleexamples'] = 'Assess the example submissions first';
$string['titlenotopen'] = 'The assessment opens on {$a}';
$string['titleoutside'] = 'You are in no group of this activity';
$string['titlesearching'] = 'Looking for a submission for you to assess';
$string['titleslow'] = 'The search is taking longer than usual';
$string['titlewaiting'] = 'There is nothing for you to assess yet';
$string['workshopsettings'] = 'Workshop settings';
