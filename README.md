# Course blueprints (local_blueprint)

Templates, shared modules and runs. A run course is linked to a template course and pulls it by hand, with a preview of what changes, until its first day; from then on it is locked (lock and unlock by hand too). A template includes module courses by reference: its copy of a module section follows the module course ("module update available", refresh). After a pull, plugins that own run data follow at once (hook `\local_blueprint\hook\after_run_pull`).

Works in plain Moodle, no other plugin needed: any course can be a blueprint. The course model (`\local_blueprint\model`) reads a course as a model (sections by key, activities by idnumber) and writes a model into a course in place. A pull copies sections, pages, labels, books and external tools (LTI) field by field, and every other activity type (quiz with its questions, assignment, forum, feedback, H5P, ...) with core backup and restore of that activity (MODE_IMPORT, no user data). A blueprint edited in Moodle only gets section keys and activity idnumbers (`bp<cmid>`, outside section 0) on its first use.

## What a pull does

- Matching: activities by idnumber, sections by key. A second pull changes only what changed in the blueprint.
- Copied activities: compared by a fingerprint of their settings and content (instance record, settings records, questions, grade items, files). Unchanged = kept; changed = replaced by a new copy in the same place (the old copy and its user data are deleted, pulls happen before the first day). Not copied: shared question banks, subsections, types without backup support.
- Completion and restrictions (blueprints without a file side): copied into the run with their references remapped (activities and grade items by idnumber, the course total, groups and groupings by name). What cannot be remapped is listed on the pull page under "Restrictions that cannot be carried" and left out. Dates stay as they are.
- Removed from the blueprint: hidden in the run (never deleted). Activities made in the run itself are never touched.
- The lock: no pull from the course start on (or locked by hand), unless a site administrator unlocks.
- Module references (`{module: <name>}`) are a Course as Code feature (local_coursecode); plain blueprints have none.

## Pages

- **Site administration > Courses > Course blueprints** (`index.php`, capability `local/blueprint:manage`): every blueprint with its linked courses (start, status: not pulled yet, up to date, behind, locked), and a form to link a course to a blueprint.
- **Review and pull** (`pull.php?id=<course>`, capability `local/blueprint:pull`; "Blueprint" in the course navigation of a linked course, setting `coursenav`): what a pull changes, Pull now, Lock now; Unlock (override) and Back to automatic lock for site administrators; Unlink.

## With local_coursecode (optional)

Course as code builds on this plugin's course model and adds, through the hooks below, files in Git, other plugins' fields (e.g. trainer notes) and activities built from files (quiz, feedback, H5P). An activity with a build source (local_coursecode's build state) is rebuilt from its files in the run, never copied by backup and restore. Then the templates and modules are folders too: `<courses>/<product>/<version>/course.yaml` (product folders with a `runs.yaml`) and `<courses>/_modules/<name>/module.yaml` (exactly one section); a template section `{module: <name>}` references a module.

## API

`\local_blueprint\upstream`: `template_model()`, `preview()`, `unresolved()`, `pull_run()`, `lock_state()` / `locked()` / `set_lock()`, `run_state()`, `link()` / `unlink()` / `blueprint_of()` / `links()` / `status()`, `claim()`, `module_updates()`, `refresh_modules()`, `sync_run()` (first pull of a new run, lock times of the run's dates).

Hooks for other plugins: `\local_blueprint\hook\extensions` (collector: `add_field()` with a `\local_blueprint\field_store` for extra page/book fields, `add_builder()` with a `\local_blueprint\builder` for activity types built from a source), `after_meta_saved`, `after_apply`, `after_run_pull`. This plugin calls no other plugin.

`\local_blueprint\model`: `course_model()`, `hash()`, `state()` / `save_state()`, `adopt()`, `mapped()`, `apply()`, `copyable()`, `fingerprint()`, `copied()`, `moodle_meta()`, `remap_availability()`, plus Moodle helpers `put_files()`, `completion()`, `time()`, `opens()`.

## Settings

`moduleprefix`: course idnumber of a module course = prefix + module name (default `module-`). `coursenav`: "Blueprint" in the course navigation of linked courses (default on). `adminnav`: "Course blueprints" listed under Site administration > Courses (default on; off for a site with its own entry point, the page stays reachable by its link).

State: table `local_blueprint_course` (per course: `content` = the course model with layout, order, meta and module references; `run` = blueprint, hash, layout and meta of the last pull; `runlock`; `link` = the blueprint of a course linked on the Course blueprints page) and table `local_blueprint_cm` (per activity: `copy` = a run activity copied by backup and restore, with the fingerprint of the blueprint activity it came from, its own fingerprint after the copy and the blueprint cmid). Rows go with their course or activity.

## Requirements

Moodle 5.2 or later (tested on 5.2 and 5.3), PHP 8.3 or later. No other plugin.

## Installation

Copy the plugin to `local/blueprint` (or install the ZIP under Site administration > Plugins > Install plugins), then run the upgrade (Site administration > Notifications, or `php admin/cli/upgrade.php`).

## Capabilities

- `local/blueprint:manage` (system; manager): the Course blueprints page, link and unlink courses.
- `local/blueprint:pull` (course; manager): review and pull the blueprint into a linked course, lock it. Grant it to editing teachers if they should pull themselves.

Unlocking a locked course (override) needs `moodle/site:config` (site administrators).

## Backup and restore

A course backup keeps the course's blueprint link (with the blueprint's id number, so a restore on another site finds it) and its lock override. The last pull state and the copy marks are left out: a restored course is linked but not pulled yet.

## Privacy

Stores who pulled a run (the run state's user). The Privacy API exports it per course; deleting keeps the row (it is the course's state) and removes the user reference.

## License

2026 Nicolas Roeschli. GNU GPL v3 or later, see https://www.gnu.org/copyleft/gpl.html.
