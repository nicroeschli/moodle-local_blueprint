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
 * Restore of local_blueprint: the link to the blueprint (by its id number, else by id on the same
 * site) and the lock override. See the backup class for what is left out.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_blueprint_plugin extends restore_local_plugin {
    /** @var string|null lock override of the backup, applied in after_restore_course() */
    private ?string $runlock = null;

    /**
     * Path of the state rows.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('blueprint_state', $this->get_pathfor('/blueprintstate'))];
    }

    /**
     * One state row: link or lock.
     *
     * @param array $data data
     */
    public function process_blueprint_state($data) {
        global $DB;
        $data = (object) $data;
        $courseid = (int) $this->task->get_courseid();
        $value = (string) $data->value;
        $userid = (int) $this->task->get_userid();
        if ($data->name === 'link') {
            // Re-pointing a run decides what the next pull imports: only for those who may link (manage).
            if ($userid <= 0 || !has_capability('local/blueprint:manage', context_system::instance(), $userid)) {
                return;
            }
            $idnumber = (string) ($data->blueprintidnumber ?? '');
            $id = $idnumber !== '' ? (int) $DB->get_field('course', 'id', ['idnumber' => $idnumber]) : 0;
            // By id only when the blueprint had no idnumber: an idnumber not found here must not fall back to an id.
            if (!$id && $idnumber === '' && $this->task->is_samesite()) {
                $id = (int) $DB->get_field('course', 'id', ['id' => (int) $value]);
            }
            if (!$id || $id === $courseid || $id === (int) SITEID) {
                return;
            }
            $value = (string) $id;
        } else {
            // The lock is decided in after_restore_course(): the restorer's course roles exist only then.
            if ($data->name === 'runlock' && in_array($value, ['locked', 'unlocked'], true)) {
                $this->runlock = $value;
            }
            return;
        }
        \local_blueprint\local\state::set('course', $courseid, (string) $data->name, $value, 0, $courseid);
    }

    /**
     * After the whole restore (roles and enrolments included): the lock override, if the restorer may set it.
     */
    public function after_restore_course() {
        $courseid = (int) $this->task->get_courseid();
        if ($this->runlock !== null && \local_blueprint\upstream::may_set_lock($courseid, $this->runlock, (int) $this->task->get_userid())) {
            \local_blueprint\local\state::set('course', $courseid, 'runlock', $this->runlock, 0, $courseid);
        }
    }
}
