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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_blueprint\local\state;
use local_blueprint\privacy\provider;

/**
 * Privacy API: who pulled a run is found, exported and removed per course; the state rows stay.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class privacy_test extends \core_privacy\tests\provider_testcase {
    public function test_find_export_delete(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        [$a, $b] = [$gen->create_course(), $gen->create_course()];
        [$u1, $u2] = [$gen->create_user(), $gen->create_user()];
        state::set('course', (int) $a->id, 'run', '{"by":' . $u1->id . '}', (int) $u1->id);
        state::set('course', (int) $b->id, 'run', '{"by":' . $u2->id . '}', (int) $u2->id);
        $ctxa = \context_course::instance($a->id);
        $ctxb = \context_course::instance($b->id);

        $ids = provider::get_contexts_for_userid((int) $u1->id)->get_contextids();
        $this->assertSame([(int) $ctxa->id], array_map('intval', $ids));
        $users = new userlist($ctxb, 'local_blueprint');
        provider::get_users_in_context($users);
        $this->assertSame([(int) $u2->id], array_map('intval', $users->get_userids()));

        provider::export_user_data(new approved_contextlist($u1, 'local_blueprint', [$ctxa->id]));
        $this->assertTrue(writer::with_context($ctxa)->has_any_data());
        $this->assertFalse(writer::with_context($ctxb)->has_any_data());

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_blueprint', [$ctxa->id]));
        $this->assertCount(0, provider::get_contexts_for_userid((int) $u1->id)->get_contextids());
        $this->assertNotNull(state::get('course', (int) $a->id, 'run'), 'the row stays');

        provider::delete_data_for_users(new approved_userlist($ctxb, 'local_blueprint', [(int) $u2->id]));
        $this->assertCount(0, provider::get_contexts_for_userid((int) $u2->id)->get_contextids());

        state::set('course', (int) $a->id, 'run', '{}', (int) $u2->id);
        provider::delete_data_for_all_users_in_context($ctxa);
        $this->assertCount(0, provider::get_contexts_for_userid((int) $u2->id)->get_contextids());
    }
}
