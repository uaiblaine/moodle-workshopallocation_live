# Claude instructions for `workshopallocation_live`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin, as rules
with a one-line reason each; keep it under ~250 lines, because every session
and every subagent pays for it on every cache write. Measurements, incidents
and the long version of a gotcha go to `docs/` (export-ignored) with a pointer
from the rule.

Plugin context: a **submission allocation method of mod_workshop** ("Live allocation", subplugin type
`workshopallocation`) that gives participants something to assess as they submit, during the assessment
phase, and tells them. It owns one table, `workshopallocation_live` (one row of settings per workshop), and
depends on core's `workshopallocation_random` for its settings class and strings, not for its algorithm. Supports Moodle **5.3 only** (`$plugin->requires =
2026100500`, `$plugin->supported = [503, 503]`). CI is the moodle-an-hochschulen reusable workflow
(through `uaiblaine/moodle-workflows`), one job, `ci-503`, in `.github/workflows/ci.yml` — **update it
when `supported` changes**. Development happens on m503; this repo is mounted into m503, m503b and
the mini cluster at `mod/workshop/allocation/live` (see `~/dev/moodle-dev/plugins.conf`).

This is a **fork** of Albert Gasset's plugin, from its 1.3 (2023120300, commit `4ba2a34`). Its
repository is not on GitHub under a name we found; new versions show up in the plugins directory
(https://moodle.org/plugins/workshopallocation_live). Compare a new one with `4ba2a34`, not with our
head. Keep his `@copyright` on the files that came from him. Releases go on from his
1.3 under the same numbering, the first one 1.4 (the owner's word, 2026-12-26), so a later release of
his may carry the same number: tell them apart by `$plugin->version`, date-based and above his. The
directory entry of this component is his: we do not publish there. Forks are never on the CAMP registry either: the listing
(`.camp/listing.yml`) and its screenshots follow the CAMP format on the owner's request, and
`camp-release.yml`, which would publish on a tag, is left out on purpose.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-workshopallocation_live --branch MOODLE_503_STABLE --php 8.4 --behat   # one full leg
mdl phpunit m503 mod/workshop/allocation/live/tests/observer_test.php                 # one file
mdl mutate moodle-workshopallocation_live "$PWD/mutations/gates.conf" --fast --branch MOODLE_503_STABLE --php 8.4
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs the gate the change's tier asks (fleet `CLAUDE.md` section 4; the
matrix, `mdl ci moodle-workshopallocation_live --matrix --behat`, for a tier-3 change) before merging: push a branch,
open the pull request, leave the merge to them. If `which mpci` prints nothing, the session was resumed on
a container that skipped the setup script: attach `moodle-dev` and run `bash cloud/setup.sh` from it.
See `moodle-dev/cloud/README.md`.

## Code layout

```
lib.php, classes/settings_form.php   the settings page, called by core's mod/workshop/allocation.php
classes/observer.php                 submission saved or deleted, phase switched -> queue task\allocate
classes/task/allocate.php            ad hoc, one per workshop: live_allocation::run()
classes/task/check_waiting.php       scheduled, every 15 min: run() for each workshop in use
classes/task/notify_reviewers.php    ad hoc, 100 people each: the message "allocated"
classes/local/live_allocation.php    the only place that allocates: lock, row, second read, insert, queue notify
classes/local/roster.php             ids only: submissions, pairs, who may take part, groups
classes/local/matcher.php, pool.php  who assesses whom; no database
classes/local/participant.php        the state of one person: waiting, assess, outside, notopen, closed...
classes/output/panel.php             its texts, for the page, the web service and the notification
classes/output/overview.php          the teacher's summary above the settings
classes/hook_callbacks.php           prints the panel at the end of mod/workshop/submission.php; amd/src/panel.js moves it up
classes/external/find_work.php       the page asks for work: run() as the author, then the new state
classes/local/configuration.php      reads and writes the table; is_live()
```

## Architecture gotchas

- **Every allocation goes through `live_allocation::run()`.** `{workshop_assessments}` has no unique index on
  submission and reviewer, and a run reads before it inserts.
- **Two protections, on purpose.** The core lock lets a run give up; the write to `timeallocated`, first in the
  transaction, holds the row until the commit, for sites whose locks do not reach every node (PgBouncer in
  transaction mode, Galera with several writers, file locks on local disks). Everything a run reads is read after
  that write, inside the transaction, which also sends the reads to the primary on a site with replicas.
- **Nothing runs in the request that saves a submission.** The observer queues a task, and the page asks for the
  allocation in a request of its own.
- **`matcher` looks only at who is short.** Never load user records or walk the class per submission: measured on
  m503 with 5,000 participants and 3 reviews, core's allocator took 0.6 to 1.3 s and 109 MB per submission and 14 to
  20 s for a backlog; this takes 0.05 s and 6 MB, and 0.2 to 0.5 s.
  `live_allocation_test::test_cost_does_not_grow_with_the_class` holds the number of queries.
- **The rules mirror core's `workshop_random_allocator::random_allocation()`** (least loaded first, one round per
  review, the three group modes) with these differences: self-assessments do not count as reviews, hidden groups
  count whoever is the current user, one submission per author counts (the older one), and an incomplete group
  waits instead of failing. `roster::submitters_with_capability()` mirrors `\workshop::get_users_with_capability()`.
- **`atleastone` also tells the original plugin's rows from ours**: `workshopallocation_live_count_per_reviewer()` moves
  only rows without it to "per reviewer", on the owner's word. Never write a row without the key.
- **A missing `atleastone` means on** (`configuration::form_data()`, the only place that reads the settings): rows of the
  original plugin do not have it, the form shows it ticked, and off leaves the last author of each class without work.
- **Who may take part is one condition, `roster::taking_part()`**: for those who receive, for reviewers who no longer
  count (`reviewers_who_left()`, only what they had not assessed; core counts them) and for one person's page
  (`serves()`, which adds "in a group"). It is `\workshop::get_users_with_capability()` plus the account. Dates, completion
  and other restrictions are not in it: core does not list people by them.
- **Whoever receives can open the activity now** (`roster::can_open()`), the question `notify_reviewers` asks before it
  sends: otherwise the work is given and nobody is told. It is asked per person, and only of those about to receive, in an
  activity or section with restrictions; after 20 people with one answer the rest is not asked (5,000 people restricted
  to a group took 8 to 16 s for the whole class before that), so one exception in a large class may be missed. During a
  page request the current user is somebody else, so a restriction of another plugin that reads `$USER` may answer wrong
  there; the notice asks again in the right name.
- **A deletion at the same moment is settled by two steps**: `live_allocation::hold_submissions()` locks the rows of the
  submissions before it writes, and `observer::submission_deleted()` deletes what a run gave meanwhile. PHPUnit covers
  each step in one process; the lock itself has no gate, since only two processes at once can show it. Shown on
  26 December 2026 over HTTP, on MariaDB 12.3 and PostgreSQL 18, 12 students at once and a teacher deleting: two
  times 40 rounds left no such assessment, and with the classes before this change they left 4 and 10 on MariaDB, 5 and 13
  on PostgreSQL.
- **`overview` filters by the teacher's own groups in separate groups mode**, as `\workshop::check_group_membership()`.
  The roster has every group, hidden ones too, because it serves the allocation. For a list of names, somebody without
  `moodle/course:viewhiddengroups` counts only groups visible to all or to their members. It is stricter than that
  method for a group that shows each member only themselves.
- **`find_work` is the only door a participant can knock on in a loop.** It runs only for `WAITING`, holds a lock of
  the user with no wait before it closes the session, and skips a run while `live_allocation::has_just_run()`. The
  tasks never skip: what the page misses (a group, an enrolment) is theirs.
- **A person is checked before a notice as the current user**: `setup_user()` comes before `is_user_visible()`. That
  answer leaves out the course, so its visibility is asked apart. `can_access_course()` is no substitute: for the
  current user it may grant temporary guest access.
- **The names in the panel are a contract with `theme_dimensions`**: its stylesheet finds the panel by `data-state` and
  the parts by `data-region` (`saved`, `label`, `title`, `description`), and its CI does not install this plugin, so a
  rename breaks the look with no red test there. `panel_test::test_a_theme_finds_the_parts` holds them. The plugin keeps
  core's markup, for the other themes.
- **"One review per submission" does not mean one per person.** "Per reviewer" is the option for that, and the
  default of the form.
- **The task is queued once per workshop.** A task already running may have read the submissions before the one that
  queues it; the page of the author and the scheduled task cover that.
- **`configuration::live_workshops_sql()` is the one condition for a run**, shared by every door: enabled, late
  submissions on, assessment phase, before its deadline (core accepts late submissions after it), course and
  activity visible (a notification for something hidden is never sent, and nothing would send it later).
- **A removal by hand is not remembered**: core raises no event for it, so the next run may give the pair back. The
  README and the help say it. Remembering it needs a table of people, and with it a real privacy provider.
- **Notifications are decided again when they are sent** (`participant::state`), since minutes may have passed.
  Who is also in a later queued task of the workshop is left to it, or both would say the same. Never skip people
  because they have a newer assessment instead: a teacher's own allocation queues no notification.
- **Core backs up no `workshopallocation` subplugin** (`backup_workshop_stepslib.php` adds the form and
  evaluation ones only), so a copy of a workshop loses these settings. The README says it.
- Three columns of the table are upstream's and unused; keep them, or a later sync conflicts.

## Testing notes

- `tests/fixtures/live_workshop.php` submits through `mod_workshop_external::add_submission()`, the door of
  the Moodle App, which ends in the same `edit_submission()` as the page.
- `tests/fixtures/test_lock_factory.php` stages contention through `$CFG->lock_factory`.
- What PHPUnit cannot show (two processes at once) was run on the mini cluster, on PostgreSQL: participants submitting
  through both web nodes at the same moment, also with a lock factory that grants everything. The same on MariaDB, with
  core's lock factory for it: two times 45 rounds of 12 students, nobody with a review too many, too few or twice.
- Mutation gates: `mutations/gates.conf`.
- Screenshots: `mdl shots moodle-workshopallocation_live` on m503, from `docs/screenshots/shots.json`. They use the
  demo course WSLIVE-DEMO there (users `wslive_*`, deadline 30 June 2027): do not delete it.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.
