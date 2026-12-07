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

namespace local_blueprint\hook;

use local_blueprint\builder;
use local_blueprint\field_store;

/**
 * Collects what other plugins add to the course model: extra HTML fields of pages and books, and activity types built
 * from a source. Dispatched once per request; the first plugin to claim a field or type keeps it.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Extra page/book fields and built activity types of the course model (add_field, add_builder).')]
#[\core\attribute\tags('course')]
final class extensions {
    /** @var field_store[] field => store */
    private array $fields = [];

    /** @var builder[] module name => builder */
    private array $builders = [];

    /**
     * Add an extra HTML field of pages and books.
     *
     * @param string $field field name
     * @param field_store $store where it is stored
     */
    public function add_field(string $field, field_store $store): void {
        $this->fields[$field] ??= $store;
    }

    /**
     * Add an activity type built from a source.
     *
     * @param string $type module name
     * @param builder $builder its builder
     */
    public function add_builder(string $type, builder $builder): void {
        $this->builders[$type] ??= $builder;
    }

    /**
     * Field => store.
     *
     * @return field_store[]
     */
    public function fields(): array {
        return $this->fields;
    }

    /**
     * Module name => builder.
     *
     * @return builder[]
     */
    public function builders(): array {
        return $this->builders;
    }
}
