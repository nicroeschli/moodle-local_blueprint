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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/recording_lock_factory.php');

/**
 * Tests of the run <-> blueprint link in plain Moodle (no course as code): claim, link, pull, preview of what a pull
 * changes, behind status, lock, unlink.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upstream::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(model::class)]
final class upstream_test extends \advanced_testcase {
    /** @var \stdClass Blueprint course (one section, one page, made in Moodle). */
    private \stdClass $bp;

    /** @var \stdClass The blueprint's page. */
    private \stdClass $page;

    /**
     * Fixture: a blueprint course made with the data generator, as a teacher would in Moodle.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->bp = $gen->create_course(['fullname' => 'Blueprint', 'numsections' => 1]);
        $DB->set_field('course_sections', 'name', 'Introduction', ['course' => $this->bp->id, 'section' => 1]);
        $this->page = $gen->create_module('page', ['course' => $this->bp->id, 'section' => 1, 'name' => 'Welcome',
            'content' => '<p>Version one.</p>', 'idnumber' => '']);
        rebuild_course_cache($this->bp->id, true);
    }

    /**
     * A new, empty run course starting in a week.
     *
     * @return \stdClass
     */
    private function new_run(): \stdClass {
        return $this->getDataGenerator()->create_course(['startdate' => time() + WEEKSECS, 'numsections' => 0]);
    }

    public function test_claim_gives_keys_and_idnumbers_once(): void {
        global $DB;
        upstream::claim($this->bp);
        $state = model::state((int) $this->bp->id);
        $this->assertCount(1, $state['layout']);
        $cm = $DB->get_record('course_modules', ['id' => $this->page->cmid]);
        $this->assertSame("bp{$cm->id}", $cm->idnumber);
        $model = upstream::template_model($this->bp, true);
        $this->assertSame(array_values($state['layout']), $model['order']);
        // A blueprint synced from files (sync base set) is left alone.
        $other = $this->getDataGenerator()->create_course(['numsections' => 1]);
        model::save_state((int) $other->id, ['layout' => [], 'base' => ['x' => 'y']]);
        upstream::claim($other);
        $this->assertSame([], model::state((int) $other->id)['layout']);
    }

    public function test_pull_copies_the_blueprint_and_preview_is_empty_after(): void {
        global $DB;
        $run = $this->new_run();
        upstream::link($run, $this->bp);
        $this->assertSame((int) $this->bp->id, (int) upstream::blueprint_of($run)->id);
        $this->assertSame([$run->id => (int) $this->bp->id], upstream::links());
        $this->assertSame('none', upstream::status($run, $this->bp));
        $this->assertNotEmpty(upstream::preview($run, upstream::template_model($this->bp, true)));
        upstream::pull_run($run, $this->bp, fn() => null);
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
        $this->assertStringContainsString('Version one.', $DB->get_field('page', 'content', ['course' => $run->id]));
        $this->assertSame('Introduction', $DB->get_field('course_sections', 'name', ['course' => $run->id, 'section' => 1]));
        $this->assertSame('current', upstream::status($run, $this->bp));
    }

    public function test_pull_drops_the_completion_cache_of_the_run(): void {
        $run = $this->new_run();
        $user = $this->getDataGenerator()->create_and_enrol($run, 'student');
        $other = $this->new_run();
        $cache = \cache::make('core', 'completion');
        $cache->set("{$user->id}_{$run->id}", ['cacherev' => 1]);
        $cache->set("{$user->id}_{$other->id}", ['cacherev' => 1]);
        upstream::link($run, $this->bp);
        upstream::pull_run($run, $this->bp, fn() => null);
        $this->assertFalse($cache->get("{$user->id}_{$run->id}"));
        $this->assertNotFalse($cache->get("{$user->id}_{$other->id}"));
    }

    public function test_blueprint_change_shows_as_behind_with_a_diff(): void {
        global $DB;
        $run = $this->new_run();
        upstream::link($run, $this->bp);
        upstream::pull_run($run, $this->bp, fn() => null);
        $DB->set_field('page', 'content', '<p>Version two.</p>', ['id' => $this->page->id]);
        $model = upstream::template_model($this->bp, true);
        $this->assertSame('behind', upstream::status($run, $this->bp));
        $diff = upstream::preview($run, $model);
        $this->assertCount(1, $diff);
        $this->assertSame('changed', $diff[0]['what']);
        // The run keeps its content until it pulls.
        $this->assertStringContainsString('Version one.', $DB->get_field('page', 'content', ['course' => $run->id]));
        upstream::pull_run($run, $this->bp, fn() => null);
        $this->assertStringContainsString('Version two.', $DB->get_field('page', 'content', ['course' => $run->id]));
        $this->assertSame([], upstream::preview($run, upstream::template_model($this->bp, true)));
    }

    public function test_lock(): void {
        $run = $this->new_run();
        $this->assertSame('', upstream::lock_state($run));
        $this->assertFalse(upstream::locked($run));
        upstream::set_lock($run, 'lock');
        $this->assertTrue(upstream::locked($run));
        upstream::set_lock($run, 'auto');
        $this->assertFalse(upstream::locked($run));
        $started = $this->getDataGenerator()->create_course(['startdate' => time() - DAYSECS]);
        $this->assertTrue(upstream::locked($started));
        upstream::set_lock($started, 'unlock');
        $this->assertFalse(upstream::locked($started));
        // Unlock and auto are for site administrators only.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        upstream::set_lock($started, 'auto');
    }

    public function test_unlink_keeps_the_content(): void {
        global $DB;
        $run = $this->new_run();
        upstream::link($run, $this->bp);
        upstream::pull_run($run, $this->bp, fn() => null);
        $this->assertTrue(upstream::linked_here($run));
        upstream::unlink($run);
        $this->assertNull(upstream::blueprint_of($run));
        $this->assertSame([], upstream::links());
        $this->assertStringContainsString('Version one.', $DB->get_field('page', 'content', ['course' => $run->id]));
    }

    public function test_module_idnumbers(): void {
        set_config('moduleprefix', 'mod-', 'local_blueprint');
        $this->assertSame('mod-welcome', upstream::module_idnumber('welcome'));
        $this->assertSame('welcome', upstream::module_name('mod-welcome'));
        $this->assertSame('', upstream::module_name('other-welcome'));
    }

    /**
     * A version is one plain folder name, and a path below a folder never leaves it (.., a separator, a symlink).
     */
    public function test_version_ok_and_subpath_stay_inside(): void {
        $this->assertTrue(upstream::version_ok('8.6'));
        foreach (['..', 'a/b', '1..2', "2.0\n", ''] as $bad) {
            $this->assertFalse(upstream::version_ok($bad), json_encode($bad));
        }
        $dir = make_request_directory();
        make_writable_directory("$dir/x");
        $outside = make_request_directory();
        symlink($outside, "$dir/x/9.9");
        symlink("$outside/not-yet", "$dir/x/9.8");
        $this->assertSame("$dir/x/2.0", upstream::subpath("$dir/x", '2.0'));
        $this->assertNull(upstream::subpath("$dir/x", '..'));
        $this->assertNull(upstream::subpath("$dir/x", '9.9'));
        $this->assertNull(upstream::subpath("$dir/x", '9.8'));
    }

    /**
     * Item 15: the review page (status, changes) only reads: no idnumbers, no state written; it still sees the section
     * under the key a pull will give it.
     */
    public function test_review_page_get_does_not_claim(): void {
        global $DB;
        $run = $this->new_run();
        upstream::link($run, $this->bp);
        $before = local\state::get('course', (int) $this->bp->id, 'content');
        view::status($run, $this->bp);
        view::changes($run, $this->bp);
        $this->assertSame('', (string) $DB->get_field('course_modules', 'idnumber', ['id' => $this->page->cmid]));
        $this->assertSame($before, local\state::get('course', (int) $this->bp->id, 'content'));
        $sid = (int) $DB->get_field('course_sections', 'id', ['course' => $this->bp->id, 'section' => 1]);
        $this->assertSame(["s$sid"], upstream::template_model($this->bp, true)['order']);
        // The pull claims (under the blueprint's lock).
        upstream::pull_run($run, $this->bp, fn() => null);
        $this->assertSame("bp{$this->page->cmid}", $DB->get_field('course_modules', 'idnumber', ['id' => $this->page->cmid]));
    }

    /**
     * Review fix: the blueprint's lock is held for the whole run pull (taken before the run's), so a second pull of the
     * same run cannot snapshot a newer blueprint version and apply it before this one's older snapshot.
     */
    public function test_pull_holds_the_blueprint_lock_while_it_writes_the_run(): void {
        global $CFG;
        $run = $this->new_run();
        $CFG->lock_factory = '\\' . recording_lock_factory::class;
        recording_lock_factory::$log = [];
        try {
            upstream::pull_run($run, $this->bp, fn() => null);
        } finally {
            unset($CFG->lock_factory);
        }
        $this->assertSame(
            ["+course_{$this->bp->id}", "+course_{$run->id}", "-course_{$run->id}", "-course_{$this->bp->id}"],
            recording_lock_factory::$log
        );
        $this->assertSame('current', upstream::status($run, $this->bp));
        try {
            upstream::pull_run($this->bp, $this->bp, fn() => null);
            $this->fail('a course pulled from itself would wait for its own lock');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('own blueprint', $e->getMessage());
        }
    }

    /**
     * Review 2: a link or pull that would close a cycle (the blueprint pulls from the run, directly or further up,
     * by link or by its last pull) is refused; pulls along it would take the two course locks in both orders.
     */
    public function test_link_and_pull_refuse_a_cycle(): void {
        $run = $this->new_run();
        upstream::pull_run($run, $this->bp, fn() => null);  // Run state only, no link: run -> bp.
        $c = $this->new_run();
        upstream::link($c, $run);  // A chain is fine: c -> run -> bp.
        foreach ([$run, $c] as $i => $from) {
            try {
                upstream::link($this->bp, $from);
                $this->fail("link $i closes a cycle");
            } catch (\moodle_exception $e) {
                $this->assertSame('linkcycle', $e->errorcode);
            }
        }
        $this->assertNull(upstream::blueprint_of($this->bp));
        try {
            upstream::pull_run($this->bp, $c, fn() => null);
            $this->fail('a pull that closes a cycle');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('blueprint cycle', $e->getMessage());
        }
        $this->assertNull(upstream::blueprint_of($this->bp));
    }

    /**
     * Item 15: a run locked after the caller's check (while it waited for the run's lock) is not pulled.
     */
    public function test_pull_rechecks_the_run_lock_inside_the_lock(): void {
        $run = $this->new_run();
        $this->assertFalse(upstream::locked($run));
        local\state::set('course', (int) $run->id, 'runlock', 'locked');
        try {
            upstream::pull_run($run, $this->bp, fn() => null);
            $this->fail('a locked run must not be pulled');
        } catch (\moodle_exception $e) {
            $this->assertSame('statuslocked', $e->errorcode);
        }
        $this->assertSame([], upstream::run_state((int) $run->id));
    }
}
