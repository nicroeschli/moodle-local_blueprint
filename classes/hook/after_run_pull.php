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

namespace local_blueprint\hook;

/**
 * Dispatched after a run course pulled its template: plugins that own run data (lock times, lab windows, completion of
 * the run's dates) follow at once.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('A run course pulled its template (course, managed activities, log callback).')]
#[\core\attribute\tags('course')]
final class after_run_pull {
    /**
     * Constructor.
     *
     * @param \stdClass $course run course
     * @param array $managed idnumber => [cmid, adef, sectionnum] of the pulled activities
     * @param mixed $say log callback ($what, $msg)
     * @param bool $plain the template is a plain blueprint (its completion and restrictions were carried already)
     */
    public function __construct(
        /** @var \stdClass run course */
        public readonly \stdClass $course,
        /** @var array pulled activities */
        public readonly array $managed,
        /** @var mixed log callback */
        public readonly mixed $say,
        /** @var bool plain blueprint template */
        public readonly bool $plain = false,
    ) {
    }
}
