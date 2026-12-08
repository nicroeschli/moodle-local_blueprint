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
 * Review and pull: what a pull of a course from its blueprint changes, the pull itself, the lock, the link.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_blueprint\upstream;
use local_blueprint\view;

require_login();
$course = get_course(required_param('id', PARAM_INT));
$context = context_course::instance($course->id);
require_capability('local/blueprint:pull', $context);
$url = new moodle_url('/local/blueprint/pull.php', ['id' => $course->id]);
$PAGE->set_url($url);
// A page about the course's link, not inside it: system context, no course index (its dimmed links of hidden
// activities fail the contrast check).
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('admin');
$str = fn(string $k, $a = null) => get_string($k, 'local_blueprint', $a);
$PAGE->set_title($str('blueprint') . ': ' . format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));
$blueprint = upstream::blueprint_of($course);
$canmanage = has_capability('local/blueprint:manage', context_system::instance());

if (($action = optional_param('action', '', PARAM_ALPHA)) !== '') {
    require_sesskey();
    if ($action === 'pull') {
        ($blueprint && !upstream::locked($course)) || throw new moodle_exception('statuslocked', 'local_blueprint');
        $n = count(upstream::preview($course, upstream::template_model($blueprint)));
        upstream::pull_run($course, $blueprint, fn() => null, (int) $USER->id);
        redirect($url, $str('pulled', $n), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'unlink') {
        ($canmanage && upstream::linked_here($course)) || throw new required_capability_exception(
            context_system::instance(),
            'local/blueprint:manage',
            'nopermissions',
            ''
        );
        upstream::unlink($course);
        redirect(
            new moodle_url('/local/blueprint/index.php'),
            $str('unlinkdone'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    upstream::set_lock($course, $action);
    redirect($url, $str('lockdone'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$data = ['backurl' => $canmanage ? (new moodle_url('/local/blueprint/index.php'))->out(false) : '',
    'formurl' => $url->out(false), 'sesskey' => sesskey(), 'hasblueprint' => (bool) $blueprint];
if ($blueprint) {
    $locked = upstream::locked($course);
    $changes = view::changes($course, $blueprint);
    $unresolved = view::unresolved($course, $blueprint);
    $state = upstream::lock_state($course);
    $data += ['blueprint' => format_string($blueprint->fullname),
        'blueprinturl' => (new moodle_url('/course/view.php', ['id' => $blueprint->id]))->out(false),
        'status' => view::status($course, $blueprint)['label'], 'lock' => view::lock_text($course),
        'changes' => $changes, 'haschanges' => (bool) $changes, 'unresolved' => $unresolved,
        'hasunresolved' => (bool) $unresolved, 'canpull' => $changes && !$locked,
        'canlock' => $state !== 'locked' && !$locked, 'canunlock' => is_siteadmin() && $locked && $state !== 'unlocked',
        'canauto' => is_siteadmin() && $state !== '', 'canunlink' => $canmanage && upstream::linked_here($course)];
}

echo $OUTPUT->header();
echo $OUTPUT->heading($str('review'));
echo $OUTPUT->render_from_template('local_blueprint/pull', $data);
echo $OUTPUT->footer();
