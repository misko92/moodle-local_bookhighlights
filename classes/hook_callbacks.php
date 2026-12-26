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

namespace local_bookhighlights;

use local_bookhighlights\local\book;

/**
 * Hook callbacks.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Load the highlighter on book pages.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE;
        if (during_initial_install() || $PAGE->pagetype !== 'mod-page-view' || !$PAGE->cm) {
            return;
        }
        $context = \context_module::instance($PAGE->cm->id);
        if (!has_capability('local/bookhighlights:highlight', $context) || !book::is_book_cm($PAGE->cm)) {
            return;
        }
        $PAGE->requires->js_call_amd('local_bookhighlights/highlighter', 'init', [
            (int)$PAGE->cm->id,
            (int)$PAGE->course->id,
            has_capability('local/bookhighlights:viewall', $context),
        ]);
    }
}
