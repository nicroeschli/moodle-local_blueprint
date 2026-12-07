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
 * Course blueprints: every blueprint with its linked courses (status, review and pull), and linking a course.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_blueprint\upstream;
use local_blueprint\view;

admin_externalpage_setup('local_blueprint_blueprints');
$url = new moodle_url('/local/blueprint/index.php');
$str = fn(string $k, $a = null) => get_string($k, 'local_blueprint', $a);

$form = new \local_blueprint\form\link($url);
if ($data = $form->get_data()) {
    $run = $DB->get_record('course', ['shortname' => trim($data->run)], '*', MUST_EXIST);
    $blueprint = $DB->get_record('course', ['shortname' => trim($data->blueprint)], '*', MUST_EXIST);
    require_capability('local/blueprint:pull', context_course::instance($run->id));
    upstream::link($run, $blueprint);
    redirect(
        new moodle_url('/local/blueprint/pull.php', ['id' => $run->id]),
        $str('linked', (object) ['run' => format_string($run->fullname), 'blueprint' => format_string($blueprint->fullname)]),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$byblueprint = [];
foreach (upstream::links() as $runid => $bpid) {
    $byblueprint[$bpid][] = $runid;
}
$blueprints = [];
$ids = $byblueprint ? array_merge(array_keys($byblueprint), ...array_values($byblueprint)) : [];
$courses = $ids ? $DB->get_records_list('course', 'id', $ids) : [];
foreach ($byblueprint as $bpid => $runids) {
    $bp = $courses[$bpid] ?? null;
    if (!$bp) {
        continue;
    }
    $runs = array_filter(array_map(fn($id) => $courses[$id] ?? null, $runids));
    usort($runs, fn($a, $b) => [$a->startdate, $a->fullname] <=> [$b->startdate, $b->fullname]);
    $rows = [];
    foreach ($runs as $run) {
        $rows[] = ['name' => format_string($run->fullname), 'courseurl' => (new moodle_url('/course/view.php', ['id' => $run->id]))
            ->out(false), 'start' => $run->startdate ? userdate($run->startdate, get_string('strftimedate', 'langconfig')) : '-',
            'status' => view::status($run, $bp)['label'],
            'pullurl' => (new moodle_url('/local/blueprint/pull.php', ['id' => $run->id]))->out(false)];
    }
    $blueprints[] = ['name' => format_string($bp->fullname), 'url' => (new moodle_url('/course/view.php', ['id' => $bp->id]))
        ->out(false), 'runs' => $rows, 'sort' => core_text::strtolower($bp->fullname)];
}
usort($blueprints, fn($a, $b) => $a['sort'] <=> $b['sort']);

echo $OUTPUT->header();
echo $OUTPUT->heading($str('blueprints'));
echo $OUTPUT->render_from_template('local_blueprint/blueprints', ['intro' => $str('blueprintsintro'),
    'blueprints' => $blueprints, 'hasblueprints' => (bool) $blueprints]);
echo $OUTPUT->heading($str('linkhead'), 3, 'h4');
$form->display();
echo $OUTPUT->footer();
