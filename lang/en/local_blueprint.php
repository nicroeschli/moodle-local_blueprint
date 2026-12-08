<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Strings of local_blueprint (en).
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['adminnav'] = 'Course blueprints in Site administration';
$string['adminnav_desc'] = 'List the Course blueprints page under Site administration > Courses. Turn it off when the site has its own entry point for blueprints; the page stays reachable by its link.';
$string['backtoblueprints'] = 'All blueprints';
$string['blueprint'] = 'Blueprint';
$string['blueprint:manage'] = 'Link courses to blueprints and see all blueprints';
$string['blueprint:pull'] = 'Pull a course from its blueprint and lock it';
$string['blueprints'] = 'Course blueprints';
$string['blueprintsintro'] = 'A blueprint is a course that other courses (runs) take their content from. A run copies the blueprint\'s sections and activities when it pulls (other activity types than pages, labels, books and external tools by Moodle backup and restore, without user data), with their completion and restrictions, after a preview of what changes. Runs are locked from their start date on, so a running course does not change under its participants.';
$string['changeadded'] = 'added';
$string['changechanged'] = 'changed';
$string['changemoved'] = 'moved';
$string['changeremoved'] = 'removed';
$string['changes'] = 'What a pull changes';
$string['changesection'] = 'Section';
$string['changesettings'] = 'completion or restrictions';
$string['courselocked'] = 'Another sync of this course (push, pull or run pull) is running; try again in a minute.';
$string['coursenav'] = 'Blueprint link in the course';
$string['coursenav_desc'] = 'Show "Blueprint" in the course navigation of linked courses, for users who may pull.';
$string['link'] = 'Link';
$string['linkblueprint'] = 'Blueprint course (short name)';
$string['linkcycle'] = 'The blueprint pulls from this run (directly or further up its chain): linking them would make a cycle.';
$string['linked'] = '{$a->run} is linked to {$a->blueprint}. Review and pull to copy the content.';
$string['linkhead'] = 'Link a course to a blueprint';
$string['linkrun'] = 'Course that takes the content (short name)';
$string['linkself'] = 'A course cannot be its own blueprint, and the site front page can be neither a blueprint nor a run.';
$string['lock'] = 'Lock now';
$string['lockauto'] = 'Back to automatic lock';
$string['lockdone'] = 'Lock state saved.';
$string['lockedauto'] = 'Locked: the course has started.';
$string['lockedhand'] = 'Locked by hand.';
$string['lockhead'] = 'Lock';
$string['lockopen'] = 'Open: pulls are possible until the course starts.';
$string['lockunlocked'] = 'Unlocked by a site administrator: pulls are possible although the course has started.';
$string['moduleprefix'] = 'Module idnumber prefix';
$string['moduleprefix_desc'] = 'Course idnumber of a module course = this prefix + the module name.';
$string['noblueprint'] = 'This course is not linked to a blueprint.';
$string['noblueprints'] = 'No course is linked to a blueprint yet.';
$string['nochanges'] = 'Nothing to pull: the course has the blueprint\'s content.';
$string['nocourse'] = 'No course has this short name.';
$string['pluginname'] = 'Course blueprints';
$string['privacy:metadata:state'] = 'State of courses and activities (run pull state, lock, blueprint link, copies).';
$string['privacy:metadata:state:courseid'] = 'Course of the row.';
$string['privacy:metadata:state:entity'] = 'Course or activity the row belongs to.';
$string['privacy:metadata:state:name'] = 'Kind of state.';
$string['privacy:metadata:state:timemodified'] = 'When the row was last changed.';
$string['privacy:metadata:state:userid'] = 'User who pulled the run (also the "by" in the pull state).';
$string['privacy:metadata:state:value'] = 'The state (JSON for a run pull: template, hash, time, by).';
$string['pull'] = 'Pull now';
$string['pulled'] = 'Pulled: {$a} change(s) copied from the blueprint.';
$string['review'] = 'Review and pull';
$string['runs'] = 'Linked courses';
$string['runstart'] = 'Starts';
$string['status'] = 'Status';
$string['statusbehind'] = 'Behind the blueprint';
$string['statuscurrent'] = 'Up to date';
$string['statuslocked'] = 'Locked';
$string['statusnone'] = 'Not pulled yet';
$string['unlink'] = 'Unlink';
$string['unlinkdone'] = 'The course is no longer linked; its content stays.';
$string['unlock'] = 'Unlock (override)';
$string['unresolved'] = '{$a->kind} "{$a->name}": a restriction ({$a->type}) refers to something that is not copied with the blueprint, so the course gets it without that restriction.';
$string['unresolvedhead'] = 'Restrictions that cannot be carried';
