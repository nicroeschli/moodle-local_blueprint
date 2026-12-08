# Course blueprints (local_blueprint)

[![Moodle Plugin CI](https://github.com/nicroeschli/moodle-local_blueprint/actions/workflows/ci.yml/badge.svg)](https://github.com/nicroeschli/moodle-local_blueprint/actions/workflows/ci.yml)

Course blueprints keep many copies of the same course in step with one source. A run course is linked to a blueprint course and pulls its content by hand, after a preview of what changes, until the run starts. From the start date on the run is locked, so a running course is not overwritten.

Any course can be a blueprint. No other plugin is needed.

## Screenshots

**Course blueprints overview** (Site administration > Courses > Course blueprints): every run of a blueprint with its start date and status.

![Course blueprints overview with runs that are locked, behind, up to date and not pulled yet](docs/blueprint-1-overview.png)

**Review and pull**: what a pull changes in this run, and which restrictions cannot be carried, before anything is written.

![Review and pull page listing changed, added and removed activities and a restriction that cannot be carried](docs/blueprint-2-review-and-pull.png)

**A run after the pull**: an ordinary Moodle course with the blueprint's sections, activities and completion; "Blueprint" in the course navigation leads back to Review and pull.

![Run course after a pull, with the Blueprint entry in the More menu](docs/blueprint-3-run-after-pull.png)

**A run that has started** is locked; only a site administrator can override the lock.

![Review and pull page of a started run: locked, with Unlock (override)](docs/blueprint-4-locked-run.png)

## How it works

1. Pick or edit a blueprint course. It is an ordinary Moodle course.
2. Link a run course to it, on the Course blueprints page.
3. Preview the changes and pull them before the course starts. At the start date the run locks.

A blueprint edited in Moodle gets section keys and activity idnumbers (`bp<cmid>`, outside section 0) on its first use. Later pulls match on them.

## Core features

### What a pull copies

- Sections, pages, labels, books and external tools (LTI) are copied field by field.
- Every other activity type (quiz with its questions, assignment, forum, feedback, H5P and others) is copied with the core backup and restore of that activity (`MODE_IMPORT`, no user data).
- Not copied: shared question banks, subsections, and activity types without backup support.

### Matching and fingerprints

- Activities are matched by idnumber, sections by key. A second pull changes only what changed in the blueprint.
- A copied activity is compared by a fingerprint of its settings and content: instance record, settings records, questions, grade items and files.
- Unchanged: kept. Changed: replaced by a new copy in the same place. The old copy and its user data are deleted, which is why pulls happen before the first day.

### Completion and restrictions

- Completion settings and access restrictions are copied with their references remapped: activities and grade items by idnumber, the course total, and groups and groupings by name.
- What cannot be remapped is listed on the pull page under "Restrictions that cannot be carried" and left out.
- Dates stay as they are.
- This applies to blueprints without a file side (see the optional integration below).

### Removed and local content

- An activity removed from the blueprint is hidden in the run, never deleted.
- Activities created in the run itself are never touched.

### The lock

- A run cannot pull from its course start on, or once it is locked by hand.
- Anyone who may pull can lock a run.
- Unlocking (override) and returning to the automatic lock need `moodle/site:config`.

### Pages

- **Course blueprints** (`index.php`, Site administration > Courses): every blueprint with its linked courses and their status (not pulled yet, up to date, behind, locked), and a form to link a course to a blueprint. Needs `local/blueprint:manage`.
- **Review and pull** (`pull.php?id=<course>`): what a pull changes, Pull now, Lock now, Unlink; for site administrators also Unlock (override) and Back to automatic lock. Needs `local/blueprint:pull`. Linked courses show "Blueprint" in the course navigation (setting `coursenav`).

## With local_coursecode (optional)

[local_coursecode](https://github.com/nicroeschli/moodle-local_coursecode) builds on this plugin through the hooks listed below. It adds course content as files in Git, other plugins' fields (for example trainer notes) and activities built from files (quiz, feedback, H5P).

- An activity with a build source is rebuilt from its files in the run, never copied by backup and restore.
- Templates and modules then are folders: `<courses>/<product>/<version>/course.yaml` (product folders with a `runs.yaml`) and `<courses>/_modules/<name>/module.yaml` (exactly one section).
- A template section `{module: <name>}` references a module. Its copy of the section follows the module course ("module update available", refresh). Plain blueprints have no module references.

## Requirements

Moodle 5.2 or later (tested on 5.2 and 5.3), PHP 8.3 or later.

## Installation

Copy the plugin to `local/blueprint`, or install the ZIP under Site administration > Plugins > Install plugins. Then run the upgrade (Site administration > Notifications, or `php admin/cli/upgrade.php`).

## Settings

Site administration > Plugins > Local plugins > Course blueprints.

| Setting | Default | Description |
| --- | --- | --- |
| `moduleprefix` | `module-` | Course idnumber of a module course = this prefix + the module name. |
| `coursenav` | on | Show "Blueprint" in the course navigation of linked courses, for users who may pull. |
| `adminnav` | on | List "Course blueprints" under Site administration > Courses. Turn it off when the site has its own entry point; the page stays reachable by its URL. |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/blueprint:manage` | System | Manager | Course blueprints page: see every blueprint, link and unlink courses. |
| `local/blueprint:pull` | Course | Manager | Review and pull the blueprint into a linked course, lock the course. Grant it to editing teachers if they should pull themselves. |
| `moodle/site:config` (core) | System | Site administrators | Unlock a locked course (override) and return it to the automatic lock. |

## Developer API

### Upstream

`\local_blueprint\upstream`: `template_model()`, `preview()`, `unresolved()`, `pull_run()`, `lock_state()`, `locked()`, `set_lock()`, `run_state()`, `link()`, `unlink()`, `blueprint_of()`, `links()`, `status()`, `claim()`, `module_updates()`, `refresh_modules()`, `sync_run()`.

`sync_run()` does the first pull of a new run and sets the lock times from the run's dates.

### Course model

`\local_blueprint\model` reads a course as a model (sections by key, activities by idnumber) and writes a model into a course in place: `course_model()`, `hash()`, `state()`, `save_state()`, `adopt()`, `mapped()`, `apply()`, `copyable()`, `fingerprint()`, `copied()`, `moodle_meta()`, `remap_availability()`. Moodle helpers: `put_files()`, `completion()`, `time()`, `opens()`.

### Hooks

This plugin calls no other plugin. Other plugins listen to these hooks:

- `\local_blueprint\hook\extensions`: collector. `add_field()` takes a `\local_blueprint\field_store` for extra page or book fields. `add_builder()` takes a `\local_blueprint\builder` for activity types built from a source.
- `\local_blueprint\hook\after_meta_saved`: a course model's meta and layout were saved.
- `\local_blueprint\hook\after_apply`: a model was written into a course.
- `\local_blueprint\hook\after_run_pull`: a pull finished, so plugins that own run data can follow at once.

### Stored state

- `local_blueprint_course`, one row set per course: `content` (the course model with layout, order, meta and module references), `run` (blueprint, hash, layout and meta of the last pull), `runlock`, and `link` (the blueprint of a course linked on the Course blueprints page).
- `local_blueprint_cm`, per activity: `copy` marks a run activity copied by backup and restore. It holds the fingerprint of the blueprint activity it came from, its own fingerprint after the copy, and the blueprint cmid.
- Rows are removed with their course or activity (events `course_deleted` and `course_module_deleted`).

## Backup and restore

A course backup keeps the course's blueprint link, with the blueprint's idnumber so a restore on another site finds it, and its lock override. The last pull state and the copy marks are left out. A restored course is linked but not pulled yet.

## Privacy

The plugin stores who pulled a run (the user in the run state). The Privacy API exports it per course. Deleting keeps the row, because it is the course's state, and removes the user reference.

## Testing

The CI workflow (`.github/workflows/ci.yml`) runs moodle-plugin-ci: phplint, phpcs, phpdoc, validate, savepoints, mustache, grunt, phpunit and behat. phpmd runs but does not fail the build.

```
moodle-plugin-ci phpunit --fail-on-warning
moodle-plugin-ci behat --profile chrome
```

- PHPUnit (`tests/`): copy of activities, state, upstream (link, pull, lock), backup and restore, privacy.
- Behat (`tests/behat/pull.feature`): reviewing and pulling as a manager, the Course blueprints page, linking a course, a locked course, and a quiz that arrives with its questions.

## License

Copyright 2026 Nicolas Roeschli. GNU GPL v3 or later, see https://www.gnu.org/copyleft/gpl.html.
