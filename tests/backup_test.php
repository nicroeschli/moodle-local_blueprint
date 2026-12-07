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

use local_blueprint\local\state;

/**
 * Backup and restore keep a course's blueprint link and lock override, not its last pull state.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_blueprint_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_blueprint_plugin::class)]
final class backup_test extends \advanced_testcase {
    /**
     * Back up a course and restore it as a new course (as Copy course does); returns the new course id.
     *
     * @param \stdClass $course course
     * @param int $restorer user who restores (0 = the session user), enrolled as editing teacher in the new course
     * @return int new course id
     */
    private function copy_course(\stdClass $course, int $restorer = 0): int {
        global $CFG, $USER;
        require_once($CFG->dirroot . "/backup/util/includes/backup_includes.php");
        require_once($CFG->dirroot . "/backup/util/includes/restore_includes.php");
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $newid = \restore_dbops::create_new_course("Copy", "COPY-" . $course->id, $course->category);
        if ($restorer) {
            // A new course from create_new_course() has no enrolment instances: assign the role directly.
            $this->getDataGenerator()->role_assign('editingteacher', $restorer, \context_course::instance($newid)->id);
        }
        $rc = new \restore_controller(
            $backupid,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $restorer ?: $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();
        return (int) $newid;
    }

    public function test_copy_keeps_link_and_lock(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $blueprint = $gen->create_course(['idnumber' => 'bp-1']);
        $run = $gen->create_course();
        upstream::link($run, $blueprint);
        state::set('course', (int) $run->id, 'runlock', 'unlocked');
        state::set('course', (int) $run->id, 'run', json_encode(['templateid' => (int) $blueprint->id, 'hash' => 'h']));

        $newid = $this->copy_course($run);

        $this->assertSame((string) $blueprint->id, state::get('course', $newid, 'link'));
        $this->assertSame('unlocked', state::get('course', $newid, 'runlock'));
        $this->assertNull(state::get('course', $newid, 'run'), 'the copy was never pulled');
        $this->assertSame((int) $blueprint->id, (int) upstream::blueprint_of(get_course($newid))->id);
        $this->assertSame('none', upstream::status(get_course($newid), $blueprint));
    }

    /**
     * An editing teacher (may restore, may not link or override the lock) restores a backup that carries a link
     * and an unlock override: neither reaches the new course.
     */
    public function test_restore_drops_link_and_unlock_without_rights(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $blueprint = $gen->create_course(['idnumber' => 'bp-1']);
        $run = $gen->create_course();
        upstream::link($run, $blueprint);
        state::set('course', (int) $run->id, 'runlock', 'unlocked');
        $teacher = $gen->create_user();

        $newid = $this->copy_course($run, (int) $teacher->id);

        $this->assertNull(state::get('course', $newid, 'link'));
        $this->assertNull(state::get('course', $newid, 'runlock'));
        $this->assertNull(upstream::blueprint_of(get_course($newid)));
    }

    /**
     * The lock rule itself: locked needs pull on the run, unlocked and auto a site admin, user 0 never.
     */
    public function test_may_set_lock_edge_cases(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $run = $gen->create_course();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $run->id, 'editingteacher');
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);
        $admin = (int) get_admin()->id;
        $this->setAdminUser();  // user 0 must not fall back to the session user

        $this->assertFalse(upstream::may_set_lock((int) $run->id, 'locked', 0));
        $this->assertFalse(upstream::may_set_lock((int) $run->id, 'unlocked', 0));
        $this->assertFalse(upstream::may_set_lock((int) $run->id, 'locked', (int) $teacher->id));
        $this->assertTrue(upstream::may_set_lock((int) $run->id, 'locked', (int) $manager->id));
        $this->assertFalse(upstream::may_set_lock((int) $run->id, 'unlocked', (int) $manager->id));
        $this->assertFalse(upstream::may_set_lock((int) $run->id, '', (int) $manager->id));
        $this->assertTrue(upstream::may_set_lock((int) $run->id, 'unlocked', $admin));
        $this->assertFalse(upstream::may_set_lock((int) $run->id, 'open', $admin));
    }

    /**
     * A manager (may link, is no site admin) keeps the link; the unlock override is still dropped.
     */
    public function test_restore_keeps_link_for_manager(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $blueprint = $gen->create_course(['idnumber' => 'bp-1']);
        $run = $gen->create_course();
        upstream::link($run, $blueprint);
        state::set('course', (int) $run->id, 'runlock', 'unlocked');
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);

        $newid = $this->copy_course($run, (int) $manager->id);

        $this->assertSame((string) $blueprint->id, state::get('course', $newid, 'link'));
        $this->assertNull(state::get('course', $newid, 'runlock'));
    }

    /**
     * The lock is decided after the whole restore. A restorer whose local/blueprint:pull comes from a
     * course role that the restore itself brings back (existing course, content and roles deleted first) keeps the
     * backup's lock; an empty lock value is never stored.
     */
    public function test_restore_lock_decided_after_roles_are_restored(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $gen = $this->getDataGenerator();
        $sys = \context_system::instance();
        $editing = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        // Pull and restoring users come from the course role only (the role is assigned in the course).
        assign_capability('local/blueprint:pull', CAP_ALLOW, $editing, $sys->id);
        assign_capability('moodle/restore:userinfo', CAP_ALLOW, $editing, $sys->id);
        assign_capability('moodle/backup:userinfo', CAP_ALLOW, $editing, $sys->id);
        $teacher = $gen->create_user();
        $run = $gen->create_course();
        $target = $gen->create_course();
        $gen->enrol_user($teacher->id, $run->id, 'editingteacher');
        $gen->enrol_user($teacher->id, $target->id, 'editingteacher');
        state::set('course', (int) $run->id, 'runlock', 'locked');

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $run->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $teacher->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'bp-lock-' . $run->id;
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $rc = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $teacher->id,
            \backup::TARGET_EXISTING_DELETING
        );
        $rc->get_plan()->get_setting('keep_roles_and_enrolments')->set_value(false);
        $rc->get_plan()->get_setting('overwrite_conf')->set_value(true);  // Course settings (and plugin data) restored.
        $this->assertTrue($rc->execute_precheck());
        \restore_dbops::delete_course_content($target->id, ['keep_roles_and_enrolments' => 0]);
        $rc->execute_plan();
        $rc->destroy();

        $this->assertTrue(
            has_capability('local/blueprint:pull', \context_course::instance($target->id), $teacher->id),
            'precondition: the restore brought the course role back'
        );
        $this->assertSame('locked', state::get('course', (int) $target->id, 'runlock'));
    }
}
