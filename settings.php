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
 * Settings of local_blueprint.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_blueprint', get_string('pluginname', 'local_blueprint'));
    $settings->add(new admin_setting_configtext(
        'local_blueprint/moduleprefix',
        get_string('moduleprefix', 'local_blueprint'),
        get_string('moduleprefix_desc', 'local_blueprint'),
        'module-',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_blueprint/coursenav',
        get_string('coursenav', 'local_blueprint'),
        get_string('coursenav_desc', 'local_blueprint'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_blueprint/adminnav',
        get_string('adminnav', 'local_blueprint'),
        get_string('adminnav_desc', 'local_blueprint'),
        1
    ));
    $ADMIN->add('localplugins', $settings);
}
// The Course blueprints page (managers without site configuration rights too). With adminnav off it stays reachable by
// its URL but is not listed under Site administration > Courses (a site with its own blueprint entry point).
$adminnav = get_config('local_blueprint', 'adminnav');
$ADMIN->add('courses', new admin_externalpage(
    'local_blueprint_blueprints',
    get_string('blueprints', 'local_blueprint'),
    new moodle_url('/local/blueprint/index.php'),
    'local/blueprint:manage',
    $adminnav !== false && !$adminnav
));
