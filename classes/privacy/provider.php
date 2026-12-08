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

namespace local_blueprint\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_blueprint\local\state;

/**
 * Privacy provider of local_blueprint: who pulled a run (the run's user and the "by" of its pull state). Context: the
 * course of the row. Deleting keeps the row (it is the course's state) and sets the user to 0.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * The stored personal data.
     *
     * @param collection $collection collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (state::SCOPES as [$table, $col]) {
            $collection->add_database_table($table, [
                $col => 'privacy:metadata:state:entity',
                'courseid' => 'privacy:metadata:state:courseid',
                'name' => 'privacy:metadata:state:name',
                'value' => 'privacy:metadata:state:value',
                'userid' => 'privacy:metadata:state:userid',
                'timemodified' => 'privacy:metadata:state:timemodified',
            ], 'privacy:metadata:state');
        }
        return $collection;
    }

    /**
     * Course contexts with rows that name the user.
     *
     * @param int $userid user id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        if ($courses = state::courses_of_user($userid)) {
            global $DB;
            [$in, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED);
            $sql = "SELECT id FROM {context} WHERE contextlevel = :level AND instanceid $in";
            $list->add_from_sql($sql, ['level' => CONTEXT_COURSE] + $params);
        }
        return $list;
    }

    /**
     * Users named by rows of a course.
     *
     * @param userlist $userlist list to fill
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_users(state::users_of_course((int) $context->instanceid));
        }
    }

    /**
     * Export the rows that name the user.
     *
     * @param approved_contextlist $contextlist contexts
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $rows = $context->contextlevel == CONTEXT_COURSE ? state::rows_of_user($userid, (int) $context->instanceid) : [];
            if ($rows) {
                $name = get_string('pluginname', 'local_blueprint');
                writer::with_context($context)->export_data([$name], (object) ['state' => $rows]);
            }
        }
    }

    /**
     * Forget all users in a context.
     *
     * @param \context $context context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context->contextlevel == CONTEXT_COURSE) {
            foreach (state::users_of_course((int) $context->instanceid) as $userid) {
                state::anonymise($userid, (int) $context->instanceid);
            }
        }
    }

    /**
     * Forget the user in the given contexts.
     *
     * @param approved_contextlist $contextlist contexts
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                state::anonymise($userid, (int) $context->instanceid);
            }
        }
    }

    /**
     * Forget the given users in a context.
     *
     * @param approved_userlist $userlist users
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_COURSE) {
            foreach ($userlist->get_userids() as $userid) {
                state::anonymise((int) $userid, (int) $context->instanceid);
            }
        }
    }
}
