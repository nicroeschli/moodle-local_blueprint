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
 * Upgrade steps of local_blueprint.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/upgradelib.php');

/**
 * Upgrade the plugin from an older version.
 *
 * @param int $oldversion installed version
 * @return bool
 */
function xmldb_local_blueprint_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();
    if ($oldversion < 2026120130) {
        // Per-course and per-activity state out of config_plugins into own tables.
        $t = new xmldb_table('local_blueprint_course');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('name', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL);
        $t->add_field('value', XMLDB_TYPE_TEXT);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $t->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $t->add_index('courseidname', XMLDB_INDEX_UNIQUE, ['courseid', 'name']);
        $t->add_index('name', XMLDB_INDEX_NOTUNIQUE, ['name']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }
        $t = new xmldb_table('local_blueprint_cm');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('name', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL);
        $t->add_field('value', XMLDB_TYPE_TEXT);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_key('cmid', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']);
        $t->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $t->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $t->add_index('cmidname', XMLDB_INDEX_UNIQUE, ['cmid', 'name']);
        $t->add_index('name', XMLDB_INDEX_NOTUNIQUE, ['name']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }
        local_blueprint_migrate_config();
        upgrade_plugin_savepoint(true, 2026120130, 'local', 'blueprint');
    }
    return true;
}
