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
 * Tests of the state tables.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_blueprint\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(state::class)]
final class state_test extends \advanced_testcase {
    /**
     * Deleting a course or an activity takes its state rows along (observers).
     */
    public function test_rows_go_with_course_and_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $run = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $run->id]);
        $keep = $gen->create_module('page', ['course' => $run->id]);
        state::set('course', (int) $run->id, 'run', '{}');
        state::set('cm', (int) $page->cmid, 'copy', '{}');
        state::set('cm', (int) $keep->cmid, 'copy', '{}');
        course_delete_module($page->cmid);
        $this->assertNull(state::get('cm', (int) $page->cmid, 'copy'));
        $this->assertSame('{}', state::get('cm', (int) $keep->cmid, 'copy'));
        delete_course($run, false);
        $this->assertSame(0, $DB->count_records('local_blueprint_course', ['courseid' => $run->id]));
        $this->assertSame(0, $DB->count_records('local_blueprint_cm', ['courseid' => $run->id]));
    }
}
