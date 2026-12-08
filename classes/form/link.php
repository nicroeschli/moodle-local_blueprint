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

namespace local_blueprint\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Link a course (run) to a blueprint course.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class link extends \moodleform {
    /**
     * Two course short names (plain text fields: the core course picker's empty list fails WCAG checks).
     */
    protected function definition(): void {
        $m = $this->_form;
        foreach (['blueprint' => 'linkblueprint', 'run' => 'linkrun'] as $name => $label) {
            $m->addElement('text', $name, get_string($label, 'local_blueprint'), ['size' => 40]);
            $m->setType($name, PARAM_TEXT);
            $m->addRule($name, null, 'required', null, 'client');
        }
        $this->add_action_buttons(false, get_string('link', 'local_blueprint'));
    }

    /**
     * Two existing, different courses, the run not the front page.
     *
     * @param array $data form data
     * @param array $files files
     * @return array errors
     */
    public function validation($data, $files): array {
        global $DB;
        $errors = parent::validation($data, $files);
        $ids = [];
        foreach (['blueprint', 'run'] as $name) {
            $ids[$name] = (int) $DB->get_field('course', 'id', ['shortname' => trim((string) $data[$name])]);
            if (!$ids[$name]) {
                $errors[$name] = get_string('nocourse', 'local_blueprint');
            }
        }
        if (!$errors && $ids['blueprint'] === SITEID) {
            $errors['blueprint'] = get_string('linkself', 'local_blueprint');
        } else if (!$errors && ($ids['run'] === $ids['blueprint'] || $ids['run'] === SITEID)) {
            $errors['run'] = get_string('linkself', 'local_blueprint');
        } else if (!$errors && \local_blueprint\upstream::leads_to(get_course($ids['blueprint']), $ids['run'])) {
            $errors['run'] = get_string('linkcycle', 'local_blueprint');
        }
        return $errors;
    }
}
