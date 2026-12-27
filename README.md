moodle-workshopallocation_live
==============================

[![Moodle Plugin CI](https://github.com/uaiblaine/moodle-workshopallocation_live/actions/workflows/ci.yml/badge.svg)](https://github.com/uaiblaine/moodle-workshopallocation_live/actions/workflows/ci.yml)

Live allocation: a submission allocation method for the Workshop activity that gives participants something to
assess as soon as they submit their own work.

Core's allocation methods need the submissions to be there first: a teacher allocates them by hand or at
random, or Moodle does it once, after the submissions deadline. With live allocation the submission and the
assessment phases run together. Each participant submits when ready, sees at once whose work to assess, and is
notified when something arrives later.

![The page of a participant's own submission right after saving: a panel at the top says that the work was saved, names the submission to assess with its deadline, and has the button Assess now](https://raw.githubusercontent.com/uaiblaine/moodle-workshopallocation_live/HEAD/docs/screenshots/camp/01-work-to-assess.png)

This is a fork of Albert Gasset's plugin, kept for Moodle 5.3. See "Credits" below.


Requirements
------------

- Moodle 5.3
- The Workshop activity and its random allocation method (`workshopallocation_random`), both part of Moodle


Installation
------------

Install the plugin like any other plugin to folder `/mod/workshop/allocation/live`.

See http://docs.moodle.org/en/Installing_plugins for details on installing Moodle plugins.

There is no site configuration. Live allocation is enabled in each workshop.

If you come from the original plugin, the update makes the workshops that count the reviews per submission, its
default, count them per reviewer, with the same number. Nothing that was already allocated changes. To go back in a
workshop, choose "per submission" in its live allocation page and save.


Usage
-----

1. In the workshop settings, enable **Late submissions**. During the assessment phase Moodle accepts only
   late submissions.
2. Open **Submissions allocation**, choose **Live allocation**, tick **Enable live allocation** and save.
3. Switch the workshop to the **Assessment phase**, and ask the participants to submit.

![The Submissions allocation page of a workshop with the method Live allocation chosen: the summary names the one submission without a reviewer, and below it Enable live allocation is ticked and Number of reviews is 1 per reviewer](https://raw.githubusercontent.com/uaiblaine/moodle-workshopallocation_live/HEAD/docs/screenshots/camp/04-settings.png)

The other options of the page:

- **Number of reviews**, counted in one of two ways:
  - **per reviewer**, when every participant must assess the same number of submissions. Each one receives them
    on arrival, but the last submissions may stay without a reviewer. This is what a new workshop starts with.
  - **per submission**, when every submission must reach that number of reviewers. Some participants assess more
    than others.
- **Give everyone something to assess**, offered when the reviews are counted per submission: whoever submits
  receives at least one submission, even when all of them already have their reviewers. It is on unless you turn
  it off.
- **Prevent reviews by peers from the same group**, offered when the workshop uses visible groups. With
  separate groups, reviewers always come from the author's own group.
- **Add self-assessments**, offered when the workshop uses self-assessment. They do not count as reviews.

While the workshop allocates, the page opens with a summary of the current situation: who has nothing to assess, who
has more submissions than configured and which submissions have no reviewer, by name, with a link to each. A teacher
limited to their own groups sees only those, and nobody through a group that hides its members, unless they may see
hidden groups.

What participants see:

- After saving their work they stay on the page of their submission, which looks for something to assess and
  shows the result: the submission to assess with a button, that there is nothing yet, that the assessment has
  not opened, or that its deadline has passed. In an activity with groups, somebody in none of them is told that a
  teacher has to add them to one.

  ![The same page for the first participant to submit: there is nothing to assess yet, and a notification will come](https://raw.githubusercontent.com/uaiblaine/moodle-workshopallocation_live/HEAD/docs/screenshots/camp/02-nothing-yet.png)

- Whoever receives something to assess gets a Moodle notification, by the bell and by email unless they change
  their preferences. This includes those who were waiting since earlier.

  ![The notifications menu of a participant, with one notification for a workshop with two submissions to assess and one that names the submission of another workshop](https://raw.githubusercontent.com/uaiblaine/moodle-workshopallocation_live/HEAD/docs/screenshots/camp/03-notification.png)

- In the Moodle app, participants submit and assess inside the activity, which lists what they have to assess once it
  is refreshed, and they receive the same notifications. The panel is on the web pages only.
- Only participants who have already submitted receive something to assess. The first one waits for the second.
- When there are several to assess, the panel says how many there are and how many are still to come.

  <img src="https://raw.githubusercontent.com/uaiblaine/moodle-workshopallocation_live/HEAD/docs/screenshots/several-phone.png" width="300" alt="The panel on a phone, in a workshop with three reviews per participant: two submissions to assess, one still to come, and the button Assess now">

When the allocation runs:

- after each submission, for everybody who is waiting;
- when the settings are saved, when the assessment phase starts and when a submission is deleted;
- every 15 minutes, for changes nothing else reports: groups, enrolments, access restrictions, a deadline that
  was extended, an activity that was shown again. Finished courses are left out.

The plugin never removes an allocation. When a reviewer leaves the course or the grouping of the activity, loses the
right to assess, or their account is suspended, before assessing, the submission counts as one without that reviewer,
and may receive another. What was already assessed stays. Nothing is allocated after the assessment deadline, nor
while the activity or its course is hidden, and nobody receives anything while an access restriction, such as a date,
keeps them out of the activity.

A teacher can still allocate by hand or at random, with two things to know. If you remove an allocation by hand,
the next run may give the same submission to the same participant again. And core's own methods do not wait for
the runs of this plugin: one that works at the same instant can still give somebody one submission too many, so do
not enable the scheduled allocation together with this one.

**Before you close the assessment phase, check the last submissions and
complete them with "Manual allocation".**

For large courses: with 5,000 participants and three reviews each, on a server of 4 virtual CPUs that also runs the
database, one more submission takes 0.1 to 0.4 seconds of processing, and the allocation of the whole class at once
less than a second, on PostgreSQL and on MariaDB, with groups and access restrictions too. The allocations of one workshop
take turns through the database, so the plugin can be used on several web servers.


Capabilities
------------

The plugin defines no capability. As with the other allocation methods, the settings page requires
`mod/workshop:allocate`.


Data stored
-----------

The plugin has one table, `workshopallocation_live`, with one row per configured workshop: whether live
allocation is enabled, the options of the page above and when the last allocation ran. The row is deleted with
the workshop. The columns `resultstatus`, `resultmessage` and `resultlog` come from the original plugin and are
never written.

It stores no personal data. The allocations it makes are ordinary assessments of the Workshop activity, and the
notifications belong to Moodle's messaging system; each of them exports and deletes its own data. A notification
waits in Moodle's queue of ad hoc tasks, with the ids of the workshop and of the people to notify, until it is
sent.

Course backups do not include these settings, because the Workshop activity offers no way to back up its
allocation methods. **After you restore, import or duplicate a workshop, enable live allocation again.**


Troubleshooting
---------------

**Participants get nothing to assess.** In order of likelihood:

1. The workshop is not in the assessment phase, its assessment deadline has passed, or it is hidden.
2. Only one participant has submitted so far.
3. The workshop was restored or duplicated, and live allocation is not enabled in the copy.
4. With separate groups, nobody else in the participant's group has submitted. With groups or a grouping, the
   participant is in no group of the activity; their own page says so.
5. The reviews are counted per submission, every submission has its reviewers, and "Give everyone something to
   assess" was turned off.
6. Cron is not running. The page of the submission still allocates, but the notifications, and the allocation for
   people who use the Moodle app, depend on it.

If the ad hoc task "Allocate the submissions of a workshop" keeps failing, its log shows the reason.

**The page says that late submissions are needed.** Enable **Late submissions** in the workshop settings.


Credits
-------

Live allocation was written by Albert Gasset, who publishes it in the
[Moodle plugins directory](https://moodle.org/plugins/workshopallocation_live). This fork starts from his
version 1.3, adds support for Moodle 5.3 and fixes the problems listed in [CHANGELOG.md](CHANGELOG.md).


Translations
------------

The English strings, the Brazilian Portuguese translation (`lang/pt_br`) and the original Catalan one
(`lang/ca`) are kept in this repository and ship in its downloads.


License
-------

This plugin is licensed under the [GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html).

Copyright: 2014-2025 Albert Gasset, 2026 Anderson Blaine
