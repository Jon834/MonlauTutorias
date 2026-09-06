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

namespace local_monlaututoria\hook;

/**
 * Fase 15 — footer hook callbacks.
 *
 * Adds the internal "Built by IT MONLAU" credit to the footer of the plugin's
 * own pages. Registering it as a hook (rather than echoing it from each of the
 * ~40 page scripts) keeps the mark in a single place and out of the business
 * logic; the callback narrows itself to this plugin's URLs so nothing changes
 * on the rest of the site.
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class footer_callbacks {

    /**
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(
        \core\hook\output\before_footer_html_generation $hook
    ): void {
        global $PAGE;

        if (during_initial_install() || !$PAGE->has_set_url()) {
            return;
        }
        if (strpos($PAGE->url->get_path(), '/local/monlaututoria/') !== 0) {
            return;
        }

        try {
            $hook->add_html($PAGE->get_renderer('local_monlaututoria')->internal_credit());
        } catch (\Throwable $e) {
            // A decorative footer credit must never take a page down.
            debugging('local_monlaututoria: could not render footer credit: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
