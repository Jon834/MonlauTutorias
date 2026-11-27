<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_monlaututoria\domain;

/**
 * Valid values for local_tut_assignment.assignmenttype.
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assignment_type {

    public const PRIMARY = 'primary';
    public const CO_TUTOR = 'co_tutor';
    public const SUPPORT = 'support';
    public const ORIENTATION = 'orientation';
    public const OTHER = 'other';

    /**
     * A regular co-tutor in simple mode, where CO_TUTOR is the "Orientador
     * SOP". Gets the same student access as the primary tutor (ficha, panel,
     * regular tutorías) but is never isprimary, so coverage and reassignment
     * keep keying off the primary tutor alone.
     *
     * @var string
     */
    public const SECOND_TUTOR = 'second_tutor';

    /**
     * Types that give the tutor access to the student (scope_service and the
     * panel), as opposed to support/orientation/other, which never do.
     *
     * @var string[]
     */
    public const ACCESS_TYPES = [self::PRIMARY, self::CO_TUTOR, self::SECOND_TUTOR];

    /**
     * @return string[]
     */
    public static function values(): array {
        return [self::PRIMARY, self::CO_TUTOR, self::SECOND_TUTOR, self::SUPPORT, self::ORIENTATION, self::OTHER];
    }

    /**
     * Every type with its label. Also the label lookup for listings, so in
     * simple mode it uses the simple-mode names (CO_TUTOR = "Orientador SOP",
     * SECOND_TUTOR = "Cotutor").
     *
     * @return array<string, string>
     */
    public static function get_options(): array {
        if (\local_monlaututoria\feature::simple_mode()) {
            return self::get_simple_options() + [
                self::SUPPORT     => get_string('assignmenttype_support', 'local_monlaututoria'),
                self::ORIENTATION => get_string('assignmenttype_orientation', 'local_monlaututoria'),
                self::OTHER       => get_string('assignmenttype_other', 'local_monlaututoria'),
            ];
        }

        return [
            self::PRIMARY      => get_string('assignmenttype_primary', 'local_monlaututoria'),
            self::CO_TUTOR     => get_string('assignmenttype_co_tutor', 'local_monlaututoria'),
            self::SECOND_TUTOR => get_string('assignmenttype_second_tutor_full', 'local_monlaututoria'),
            self::SUPPORT      => get_string('assignmenttype_support', 'local_monlaututoria'),
            self::ORIENTATION  => get_string('assignmenttype_orientation', 'local_monlaututoria'),
            self::OTHER        => get_string('assignmenttype_other', 'local_monlaututoria'),
        ];
    }

    /**
     * Fase 14 — in simple mode only these types matter: the co-tutor
     * (CO_TUTOR) is the "Orientador SOP", and SECOND_TUTOR is a regular
     * co-tutor.
     *
     * @return array<string, string>
     */
    public static function get_simple_options(): array {
        return [
            self::PRIMARY      => get_string('assignmenttype_primary', 'local_monlaututoria'),
            self::SECOND_TUTOR => get_string('assignmenttype_second_tutor', 'local_monlaututoria'),
            self::CO_TUTOR     => get_string('assignmenttype_sop', 'local_monlaututoria'),
        ];
    }
}
