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
 * Test fixture for upstream_test: a lock factory that records the course locks.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_blueprint;

defined('MOODLE_INTERNAL') || die();

/**
 * Lock factory that logs the local_blueprint course locks taken (+) and released (-), in order.
 */
class recording_lock_factory extends \core\lock\db_record_lock_factory {
    /** @var string[] lock events */
    public static array $log = [];

    /** @var string[] lock key => resource */
    private static array $names = [];

    /** @var string lock type */
    private string $kind;

    /**
     * Factory of a lock type.
     *
     * @param string $type lock type
     */
    public function __construct($type) {
        parent::__construct($type);
        $this->kind = $type;
    }

    #[\Override]
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        $lock = parent::get_lock($resource, $timeout, $maxlifetime);
        if ($lock && $this->kind === 'local_blueprint') {
            self::$log[] = "+$resource";
            self::$names[$lock->get_key()] = $resource;
        }
        return $lock;
    }

    #[\Override]
    public function release_lock(\core\lock\lock $lock) {
        if ($this->kind === 'local_blueprint') {
            self::$log[] = '-' . (self::$names[$lock->get_key()] ?? $lock->get_key());
        }
        return parent::release_lock($lock);
    }
}
