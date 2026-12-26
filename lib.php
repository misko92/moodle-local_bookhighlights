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

/**
 * Library callbacks.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove highlights when a book page is deleted.
 *
 * @param stdClass $cm
 */
function local_bookhighlights_pre_course_module_delete($cm): void {
    global $DB;
    $DB->delete_records('local_bookhighlights', ['cmid' => $cm->id]);
}

/**
 * Remove highlights when a course is deleted.
 *
 * @param stdClass $course
 */
function local_bookhighlights_pre_course_delete($course): void {
    global $DB;
    $DB->delete_records('local_bookhighlights', ['courseid' => $course->id]);
}

/**
 * Add "Book highlights" (class report) to the course navigation for teachers.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 */
function local_bookhighlights_extend_navigation_course($navigation, $course, $context): void {
    if (has_capability('local/bookhighlights:viewall', $context)) {
        $navigation->add(
            get_string('classhighlights', 'local_bookhighlights'),
            new moodle_url('/local/bookhighlights/report.php', ['id' => $course->id]),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_bookhighlights_report',
            new pix_icon('i/report', '')
        );
    }
}
