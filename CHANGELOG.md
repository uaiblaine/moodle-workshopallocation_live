# Changelog

All notable changes to this fork are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## v1.4 (2026122604) - 2026-12-27

First version of the fork, from version 1.3 (2023120300) of the original plugin.

### Added

- Support for Moodle 5.3, which is now the only version supported.
- After submitting, participants see on the same page what to assess, or why there is nothing yet, such as being in no
  group of the activity. A theme can style
  each part of that panel by its name (`data-region`) and by the state of the panel (`data-state`).
- Participants are notified when they receive something to assess.
- The allocation also runs when the settings are saved, when the assessment phase starts, when a submission is
  deleted, and every 15 minutes for whoever is still waiting.
- "Give everyone something to assess", for reviews counted per submission. Workshops set up with the original plugin
  have it on.
- The settings page shows who has nothing to assess, who has more than configured and which submissions have no
  reviewer. A teacher limited to their own groups sees only those, and nobody through a group that hides its members.
- A privacy provider. Without one, Moodle listed the plugin as not compliant with its privacy API.
- Help for "Enable live allocation", and a Brazilian Portuguese translation.
- PHPUnit and Behat tests, mutation gates and continuous integration.

### Changed

- The plugin no longer runs core's random allocation on the whole class. It follows the same rules, and looks
  only at who is waiting. With 5,000 participants a submission took about one second and 109 MB; it takes about
  0.05 seconds and 6 MB.
- The allocation no longer runs while the submission is being saved.
- New workshops count the reviews per reviewer. So do, from this update on, the workshops set up with the original
  plugin, which counted per submission unless the teacher changed it. What was already allocated stays.
- Nothing is allocated after the assessment deadline, while the activity or its course is hidden, or once late
  submissions are turned off. Nobody receives what an access restriction, such as a date, keeps them from opening.
- When the workshop does not accept late submissions, the page says what to enable, and shows the link to the
  workshop settings only to people who can change them.

### Fixed

- Participants who submitted at the same moment received more submissions than configured, sometimes the same one
  twice. The allocations of one workshop now take turns, on any number of web servers.
- A participant saw an error page right after submitting when the workshop used separate groups and a group had
  authors but no reviewer, or when the settings could not be read. The submission was saved, but nobody received
  anything to assess.
- Members of a group with hidden membership got no reviewers when a participant's submission started the
  allocation, and with a grouping the participant saw an error page.
- A participant who saved twice at the same moment got two submissions, and from then on the allocation failed
  for the others too. The older submission counts now.
- A submission whose reviewer left the course or the grouping, or lost the right to assess, before assessing it counted
  as reviewed, and never got another one.
- Self-assessments were still added after the workshop stopped using self-assessment, and counted as one of the
  reviews.
- A number of reviews outside the menu was stored as empty, and every later submission failed.
