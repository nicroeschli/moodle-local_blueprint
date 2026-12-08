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
 * Navigation of local_blueprint.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * "Blueprint" in the course navigation of a linked course, for users who may pull (setting coursenav).
 *
 * @param navigation_node $navigation course navigation
 * @param stdClass $course course
 * @param context $context course context
 */
function local_blueprint_extend_navigation_course($navigation, $course, $context) {
    if (
        !get_config('local_blueprint', 'coursenav') || !has_capability('local/blueprint:pull', $context)
            || !\local_blueprint\upstream::blueprint_of($course)
    ) {
        return;
    }
    $navigation->add(
        get_string('blueprint', 'local_blueprint'),
        new moodle_url('/local/blueprint/pull.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_blueprint_pull',
        new pix_icon('i/reload', '')
    );
}
