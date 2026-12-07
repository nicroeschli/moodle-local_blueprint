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
 * Backup of local_blueprint: which blueprint a course follows (its link, with the blueprint's id
 * number so a restore on another site finds it) and its lock override. A run's last pull state and the activity copy
 * marks are not backed up: they name sections and activities of the original, so the restored course is linked but
 * never pulled, and its next pull compares it with the blueprint afresh.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_blueprint_plugin extends backup_local_plugin {
    /**
     * Link and lock of the course.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        global $DB;
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $state = new backup_nested_element('blueprintstate', ['id'], ['name', 'value', 'blueprintidnumber']);
        $wrapper->add_child($state);
        // The link's value is the blueprint id as text (no cast of the lock's text to a number).
        $same = $DB->sql_concat("''", 'b.id') . ' = ' . $DB->sql_compare_text('s.value');
        $state->set_source_sql("SELECT s.id, s.name, s.value, b.idnumber AS blueprintidnumber
            FROM {local_blueprint_course} s LEFT JOIN {course} b ON s.name = 'link' AND $same
            WHERE s.courseid = ? AND s.name IN ('link', 'runlock')", [backup::VAR_COURSEID]);
        return $plugin;
    }
}
