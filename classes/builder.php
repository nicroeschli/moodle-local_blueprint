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
 * Builds an activity type from a build source instead of copying it (e.g. a quiz from its files).
 *
 * Contributed through the hook \local_blueprint\hook\extensions.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface builder {
    /**
     * Build or update the activity in a course section (an unchanged source changes nothing).
     *
     * @param \stdClass $course course
     * @param int $sectionnum section number
     * @param array $adef activity definition
     * @param string $dir source folder
     * @param callable $say log callback ($what, $msg)
     * @return int course module id
     */
    public function build(\stdClass $course, int $sectionnum, array $adef, string $dir, callable $say): int;

    /**
     * The build state of a built activity (its source, when it has one: key src).
     *
     * @param int $cmid course module id
     * @return array state
     */
    public function built_state(int $cmid): array;
}
