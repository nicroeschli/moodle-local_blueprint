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

namespace local_blueprint;

/**
 * Tests of the activities a pull copies by core backup and restore (quiz with its questions, assignment, forum,
 * feedback, H5P), their update on a changed blueprint, and the completion and restrictions a plain blueprint carries
 * to its runs with their references remapped.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upstream::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(model::class)]
final class copy_test extends \advanced_testcase {
    /** @var \stdClass Blueprint course (two sections, made in Moodle). */
    private \stdClass $bp;

    /**
     * Fixture: a blueprint course with two named sections, as a teacher would make it in Moodle.
     */
    protected function setUp(): void {
        global $DB, $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;
        $CFG->enableavailability = 1;
        $this->bp = $this->getDataGenerator()->create_course(['fullname' => 'Blueprint', 'numsections' => 2,
            'enablecompletion' => 1]);
        $DB->set_field('course_sections', 'name', 'Introduction', ['course' => $this->bp->id, 'section' => 1]);
        $DB->set_field('course_sections', 'name', 'Check', ['course' => $this->bp->id, 'section' => 2]);
    }

    /**
     * A new, empty run course starting in a week, linked to the blueprint.
     *
     * @return \stdClass run course
     */
    private function new_run(): \stdClass {
        $run = $this->getDataGenerator()->create_course(['startdate' => time() + WEEKSECS, 'numsections' => 0,
            'enablecompletion' => 1]);
        upstream::link($run, $this->bp);
        return $run;
    }

    /**
     * Pull the blueprint into the run (fresh model).
     *
     * @param \stdClass $run run course
     */
    private function pull(\stdClass $run): void {
        upstream::pull_run($run, $this->bp, fn() => null);
    }

    /**
     * The run's activities of a type: cm records with idnumber and section number.
     *
     * @param \stdClass $run run course
     * @param string $type module name
     * @return array cm records
     */
    private function run_cms(\stdClass $run, string $type): array {
        global $DB;
        return array_values($DB->get_records_sql("SELECT cm.*, s.section AS sectionnum FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module JOIN {course_sections} s ON s.id = cm.section
            WHERE cm.course = ? AND m.name = ? AND cm.deletioninprogress = 0", [$run->id, $type]));
    }

    /**
     * A quiz in the blueprint with one true/false question in the quiz's own question bank.
     *
     * @param int $section section number
     * @return \stdClass quiz (with cmid)
     */
    private function quiz(int $section = 2): \stdClass {
        $gen = $this->getDataGenerator();
        $quiz = $gen->create_module('quiz', ['course' => $this->bp->id, 'section' => $section, 'name' => 'Final check',
            'idnumber' => '']);
        $qgen = $gen->get_plugin_generator('core_question');
        $cat = $qgen->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $q = $qgen->create_question('truefalse', null, ['category' => $cat->id, 'name' => 'Is the sky blue?']);
        quiz_add_quiz_question($q->id, $quiz);
        return $quiz;
    }

    public function test_quiz_is_copied_with_its_questions(): void {
        global $DB;
        $this->quiz();
        $run = $this->new_run();
        $this->assertSame(['added'], array_unique(array_column(array_filter(
            upstream::preview($run, upstream::template_model($this->bp, true)),
            fn($c) => $c['kind'] === 'quiz'
        ), 'what')));
        $this->pull($run);
        $cms = $this->run_cms($run, 'quiz');
        $this->assertCount(1, $cms);
        $this->assertSame(2, (int) $cms[0]->sectionnum);
        $this->assertStringStartsWith('bp', $cms[0]->idnumber);
        $this->assertSame('Final check', $DB->get_field('quiz', 'name', ['id' => $cms[0]->instance]));
        $this->assertSame(1, $DB->count_records('quiz_slots', ['quizid' => $cms[0]->instance]));
        $names = $DB->get_fieldset_sql("SELECT q.name FROM {question_references} qr
            JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
            JOIN {question} q ON q.id = qv.questionid WHERE qr.usingcontextid = ?", [\context_module::instance($cms[0]->id)->id]);
        $this->assertSame(['Is the sky blue?'], $names);
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
    }

    public function test_second_pull_updates_instead_of_duplicating(): void {
        global $DB;
        $quiz = $this->quiz();
        $run = $this->new_run();
        $this->pull($run);
        $first = $this->run_cms($run, 'quiz')[0];
        // Unchanged blueprint: the copy stays (same course module).
        $this->pull($run);
        $this->assertSame([$first->id], array_column($this->run_cms($run, 'quiz'), 'id'));
        $this->assertSame('current', upstream::status($run, $this->bp));
        // Changed blueprint activity: shown in the preview, then replaced in the same place with the same idnumber.
        $DB->update_record('quiz', (object) ['id' => $quiz->id, 'name' => 'Final check v2', 'timemodified' => time() + 1]);
        $diff = upstream::preview($run, upstream::template_model($this->bp, true));
        $this->assertSame('behind', upstream::status($run, $this->bp));
        $this->assertSame([['what' => 'changed', 'kind' => 'quiz', 'name' => 'Final check v2']], $diff);
        $this->pull($run);
        $cms = $this->run_cms($run, 'quiz');
        $this->assertCount(1, $cms);
        $this->assertNotEquals($first->id, $cms[0]->id);
        $this->assertSame($first->idnumber, $cms[0]->idnumber);
        $this->assertSame('Final check v2', $DB->get_field('quiz', 'name', ['id' => $cms[0]->instance]));
        $this->assertSame(1, $DB->count_records('quiz_slots', ['quizid' => $cms[0]->instance]));
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
        // A copy edited in the run differs from the blueprint again: the next pull restores the blueprint's.
        $DB->set_field('quiz', 'name', 'Edited in the run', ['id' => $cms[0]->instance]);
        $this->assertCount(1, upstream::preview($run, upstream::template_model($this->bp, true)));
    }

    /**
     * Activity types besides the quiz: name of a check that the content came along.
     *
     * @return array type => [type]
     */
    public static function types_provider(): array {
        return ['assignment' => ['assign'], 'forum' => ['forum'], 'feedback' => ['feedback'], 'h5p' => ['h5pactivity']];
    }

    /**
     * Each activity type is copied with its settings and content.
     *
     * @param string $type module name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('types_provider')]
    public function test_activity_type_is_copied(string $type): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $mod = $gen->create_module($type, ['course' => $this->bp->id, 'section' => 1, 'name' => "My $type",
            'idnumber' => '', 'intro' => "<p>About $type.</p>"]);
        if ($type === 'feedback') {
            $gen->get_plugin_generator('mod_feedback')->create_item_multichoice($mod, ['name' => 'How was it?']);
        }
        $run = $this->new_run();
        $this->pull($run);
        $cms = $this->run_cms($run, $type);
        $this->assertCount(1, $cms);
        $rec = $DB->get_record($type, ['id' => $cms[0]->instance]);
        $this->assertSame("My $type", $rec->name);
        $this->assertStringContainsString("About $type.", $rec->intro);
        if ($type === 'feedback') {
            $items = $DB->get_fieldset_select('feedback_item', 'name', 'feedback = ?', [$rec->id]);
            $this->assertSame(['How was it?'], array_values($items));
        }
        if ($type === 'h5pactivity') {
            $ctxid = \context_module::instance($cms[0]->id)->id;
            $files = get_file_storage()->get_area_files($ctxid, 'mod_h5pactivity', 'package', 0, 'id', false);
            $this->assertCount(1, $files);
        }
        $this->pull($run);
        $this->assertCount(1, $this->run_cms($run, $type));
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
    }

    public function test_removed_activity_is_hidden_in_the_run(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->bp->id, 'section' => 1,
            'name' => 'Task', 'idnumber' => '']);
        $run = $this->new_run();
        $this->pull($run);
        \core_courseformat\formatactions::cm($this->bp->id)->delete((int) $assign->cmid);
        $diff = upstream::preview($run, upstream::template_model($this->bp, true));
        $this->assertSame([['what' => 'removed', 'kind' => 'assign', 'name' => 'Task']], $diff);
        $this->pull($run);
        $cms = $this->run_cms($run, 'assign');
        $this->assertCount(1, $cms);
        $this->assertSame(0, (int) $cms[0]->visible);
        // An activity made in the run itself is never touched by a pull.
        $own = $this->getDataGenerator()->create_module('forum', ['course' => $run->id, 'section' => 1, 'idnumber' => 'mine']);
        $this->pull($run);
        $this->assertSame(1, (int) get_coursemodule_from_id('forum', $own->cmid)->visible);
    }

    public function test_completion_and_restrictions_are_remapped(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $page = $gen->create_module('page', ['course' => $this->bp->id, 'section' => 1, 'name' => 'Read me', 'idnumber' => '',
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1]);
        $quiz = $this->quiz();
        $group = $gen->create_group(['courseid' => $this->bp->id, 'name' => 'Blueprint only']);
        $quizgi = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id,
            'courseid' => $this->bp->id]);
        // The quiz opens after the page is completed; it is also limited to a group that only the blueprint has.
        $DB->set_field('course_modules', 'availability', json_encode(['op' => '&', 'showc' => [true, false], 'c' => [
            ['type' => 'completion', 'cm' => (int) $page->cmid, 'e' => COMPLETION_COMPLETE],
            ['type' => 'group', 'id' => (int) $group->id]]]), ['id' => $quiz->cmid]);
        // Section 2 needs 50% in the quiz.
        $DB->set_field('course_sections', 'availability', json_encode(['op' => '&', 'showc' => [true], 'c' => [
            ['type' => 'grade', 'id' => (int) $quizgi->id, 'min' => 50]]]), ['course' => $this->bp->id, 'section' => 2]);
        rebuild_course_cache($this->bp->id, true);
        $run = $this->new_run();
        $tpl = upstream::template_model($this->bp, true);
        $unresolved = upstream::unresolved($run, $this->bp, $tpl);
        $this->assertSame([['kind' => 'quiz', 'name' => 'Final check', 'type' => 'group']], $unresolved);
        $this->pull($run);
        $runpage = $this->run_cms($run, 'page')[0];
        $runquiz = $this->run_cms($run, 'quiz')[0];
        $this->assertSame(COMPLETION_TRACKING_AUTOMATIC, (int) $runpage->completion);
        $this->assertSame(1, (int) $runpage->completionview);
        $av = json_decode($runquiz->availability, true);
        $this->assertCount(1, $av['c']);
        $this->assertSame((int) $runpage->id, (int) $av['c'][0]['cm']);
        $this->assertSame([true], $av['showc']);
        $rungi = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $runquiz->instance,
            'courseid' => $run->id]);
        $sec = json_decode($DB->get_field('course_sections', 'availability', ['course' => $run->id, 'section' => 2]), true);
        $this->assertSame((int) $rungi->id, (int) $sec['c'][0]['id']);
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
        // A changed rule in the blueprint is a settings change in the preview, carried by the next pull.
        $DB->set_field('course_modules', 'completionview', 0, ['id' => $page->cmid]);
        $DB->set_field('course_modules', 'completion', COMPLETION_TRACKING_MANUAL, ['id' => $page->cmid]);
        $diff = upstream::preview($run, upstream::template_model($this->bp, true));
        $this->assertSame([['what' => 'changed', 'kind' => 'page', 'name' => 'Read me', 'detail' => 'settings']], $diff);
        $this->pull($run);
        $this->assertSame(COMPLETION_TRACKING_MANUAL, (int) $DB->get_field('course_modules', 'completion', ['id' => $runpage->id]));
        // A group with the same name in the run: the group restriction is carried too.
        $rungroup = $gen->create_group(['courseid' => $run->id, 'name' => 'Blueprint only']);
        $this->assertSame([], upstream::unresolved($run, $this->bp, upstream::template_model($this->bp, true)));
        upstream::pull_run($run, $this->bp, fn() => null);
        $av = json_decode($DB->get_field('course_modules', 'availability', ['id' => $runquiz->id]), true);
        $this->assertSame((int) $rungroup->id, (int) $av['c'][1]['id']);
    }

    public function test_locked_run_gets_no_copy(): void {
        $this->quiz();
        $run = $this->new_run();
        upstream::set_lock($run, 'lock');
        $this->assertTrue(upstream::locked($run));
        // The sync's first pull skips locked runs; the pull page refuses (Pull now is not offered).
        upstream::sync_run($run, $this->bp, upstream::locked($run), fn() => null);
        $this->assertSame([], $this->run_cms($run, 'quiz'));
        $this->assertNotEmpty(upstream::preview($run, upstream::template_model($this->bp, true)));
    }

    public function test_activity_built_from_files_is_not_copied(): void {
        $quiz = $this->quiz();
        // A plugin that builds quizzes from a source (hook extensions): runs rebuild the quiz from there, never copy it.
        $builder = new class implements \local_blueprint\builder {
            /** @var array cmid => build state */
            public array $states = [];

            /**
             * Not called by template_model().
             *
             * @param \stdClass $course course
             * @param int $sectionnum section number
             * @param array $adef activity definition
             * @param string $dir source folder
             * @param callable $say log callback
             * @return int course module id
             */
            public function build(\stdClass $course, int $sectionnum, array $adef, string $dir, callable $say): int {
                return 0;
            }

            /**
             * The stored build state.
             *
             * @param int $cmid course module id
             * @return array state
             */
            public function built_state(int $cmid): array {
                return $this->states[$cmid] ?? [];
            }
        };
        $builder->states[(int) $quiz->cmid] = ['src' => ['adef' => ['type' => 'quiz', 'name' => 'Final check'], 'dir' => '/x']];
        $this->redirectHook(
            \local_blueprint\hook\extensions::class,
            fn(\local_blueprint\hook\extensions $hook) => $hook->add_builder('quiz', $builder)
        );
        $model = upstream::template_model($this->bp, true);
        $acts = array_merge(...array_map(fn($s) => $s['activities'], array_values($model['sections'])));
        $this->assertCount(1, $acts);
        $this->assertArrayNotHasKey('copy', $acts[0]);
        $this->assertSame('/x', $acts[0]['src']['dir']);
    }
}
