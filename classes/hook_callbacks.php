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
     * Add the book menu and load the highlighter on book pages.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE;
        if (during_initial_install() || $PAGE->pagetype !== 'mod-page-view' || !$PAGE->cm) {
            return;
        }
        if (!book::is_book_cm($PAGE->cm)) {
            return;
        }
        // Worked examples: "Show solution" buttons (for everyone who can see the page).
        $PAGE->requires->js_call_amd('local_bookhighlights/examples', 'init');
        $toc = \local_bookhighlights\local\contents::html($PAGE->cm);
        if ($toc !== '') {
            $PAGE->requires->js_call_amd('local_bookhighlights/toc', 'init');
        }
        $context = \context_module::instance($PAGE->cm->id);
        $canhighlight = has_capability('local/bookhighlights:highlight', $context);
        $slot = $canhighlight ? \local_bookhighlights\local\contents::bar_slot() : '';
        if ($toc . $slot !== '') {
            // Placed before the first paint by a small inline script, so nothing jumps when the JS loads.
            $hook->add_html($toc . $slot . \local_bookhighlights\local\contents::early_script());
        }
        if (!$canhighlight) {
            return;
        }
        $PAGE->requires->js_call_amd('local_bookhighlights/highlighter', 'init', [
            (int)$PAGE->cm->id,
            (int)$PAGE->course->id,
            has_capability('local/bookhighlights:viewall', $context),
        ]);
    }
}
