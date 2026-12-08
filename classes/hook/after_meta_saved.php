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
 * Dispatched after a course's model meta and layout were saved (pull, run pull): plugins that keep data per section
 * follow.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('A course model\'s meta and layout were saved (courseid, meta, layout).')]
#[\core\attribute\tags('course')]
final class after_meta_saved {
    /**
     * Constructor.
     *
     * @param int $courseid course id
     * @param array $meta code-only meta
     * @param array $layout sectionid => key
     */
    public function __construct(
        /** @var int course id */
        public readonly int $courseid,
        /** @var array code-only meta */
        public readonly array $meta,
        /** @var array sectionid => key */
        public readonly array $layout,
    ) {
    }
}
