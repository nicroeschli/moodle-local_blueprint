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

namespace local_blueprint;

/**
 * Shared parts of the Course blueprints pages (index.php, pull.php): status, lock and the changes of a pull as text.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view {
    /**
     * Lock state of a run as a sentence.
     *
     * @param \stdClass $course run course
     * @return string text
     */
    public static function lock_text(\stdClass $course): string {
        $s = upstream::lock_state($course);
        $key = $s === 'locked' ? 'lockedhand' : ($s === 'unlocked' ? 'lockunlocked'
            : (upstream::locked($course) ? 'lockedauto' : 'lockopen'));
        return get_string($key, 'local_blueprint');
    }

    /**
     * Status of a run against its blueprint: key (none, current, behind, locked) and label.
     *
     * @param \stdClass $run run course
     * @param \stdClass $blueprint blueprint course
     * @return array ['key', 'label']
     */
    public static function status(\stdClass $run, \stdClass $blueprint): array {
        $key = upstream::status($run, $blueprint);
        if ($key !== 'current' && upstream::locked($run)) {
            $key = 'locked';
        }
        return ['key' => $key, 'label' => get_string("status$key", 'local_blueprint')];
    }

    /**
     * What a pull of the run would change, as rows for the template.
     *
     * @param \stdClass $run run course
     * @param \stdClass $blueprint blueprint course
     * @return array rows (what, kind, name)
     */
    public static function changes(\stdClass $run, \stdClass $blueprint): array {
        $out = [];
        foreach (upstream::preview($run, upstream::template_model($blueprint)) as $c) {
            $out[] = ['what' => get_string("change{$c['what']}", 'local_blueprint'), 'key' => $c['what'],
                'kind' => self::kind($c['kind']), 'name' => format_string($c['name']),
                'detail' => isset($c['detail']) ? get_string('changesettings', 'local_blueprint') : ''];
        }
        return $out;
    }

    /**
     * Restrictions of the blueprint that a pull cannot carry, as sentences.
     *
     * @param \stdClass $run run course
     * @param \stdClass $blueprint blueprint course
     * @return array rows (text)
     */
    public static function unresolved(\stdClass $run, \stdClass $blueprint): array {
        $out = [];
        foreach (upstream::unresolved($run, $blueprint, upstream::template_model($blueprint)) as $u) {
            $out[] = ['text' => get_string('unresolved', 'local_blueprint', (object) ['kind' => self::kind($u['kind']),
                'name' => format_string($u['name']), 'type' => $u['type']])];
        }
        return $out;
    }

    /**
     * Name of a kind of change: section or an activity type.
     *
     * @param string $kind section or module name
     * @return string name
     */
    private static function kind(string $kind): string {
        return $kind === 'section' ? get_string('changesection', 'local_blueprint') : get_string('modulename', $kind);
    }
}
