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
 * Stores an extra HTML field of pages and books (e.g. trainer notes) that the course model carries along.
 *
 * Contributed through the hook \local_blueprint\hook\extensions.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface field_store {
    /**
     * The field of a page.
     *
     * @param string $field field name
     * @param int $pageid page id
     * @return string|null HTML, null when none
     */
    public function get_page(string $field, int $pageid): ?string;

    /**
     * Write the field of a page.
     *
     * @param string $field field name
     * @param int $pageid page id
     * @param string $html HTML ('' = none)
     * @return bool changed
     */
    public function put_page(string $field, int $pageid, string $html): bool;

    /**
     * The field of a book's chapters.
     *
     * @param string $field field name
     * @param int $bookid book id
     * @return array chapter id => HTML
     */
    public function get_book(string $field, int $bookid): array;

    /**
     * Write the field of a book's chapters.
     *
     * @param string $field field name
     * @param int $bookid book id
     * @param array $html chapter id => HTML
     * @return bool changed
     */
    public function put_book(string $field, int $bookid, array $html): bool;
}
