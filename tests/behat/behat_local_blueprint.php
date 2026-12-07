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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use local_blueprint\upstream;

/**
 * Behat steps of local_blueprint: link a run to a blueprint, open its pull page.
 *
 * @package    local_blueprint
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_blueprint extends behat_base {
    /**
     * Link a run course to a blueprint course (both by shortname), as the Course blueprints page does.
     *
     * @Given /^the course "(?P<run_string>(?:[^"]|\\")*)" is linked to the blueprint "(?P<bp_string>(?:[^"]|\\")*)"$/
     * @param string $run run course shortname
     * @param string $bp blueprint course shortname
     */
    public function the_course_is_linked_to_the_blueprint(string $run, string $bp): void {
        global $DB;
        upstream::link(
            $DB->get_record('course', ['shortname' => $run], '*', MUST_EXIST),
            $DB->get_record('course', ['shortname' => $bp], '*', MUST_EXIST)
        );
    }

    /**
     * Open the review and pull page of a course.
     *
     * @Given /^I am on the blueprint page of course "(?P<run_string>(?:[^"]|\\")*)"$/
     * @param string $run run course shortname
     */
    public function i_am_on_the_blueprint_page_of_course(string $run): void {
        global $DB;
        $id = $DB->get_field('course', 'id', ['shortname' => $run], MUST_EXIST);
        $this->execute('behat_general::i_visit', [new moodle_url('/local/blueprint/pull.php', ['id' => $id])]);
    }
}
