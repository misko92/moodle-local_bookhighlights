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
 * Class highlights: course list of book pages, or one page as a heatmap.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_bookhighlights\local\book;

$cmid = optional_param('cmid', 0, PARAM_INT);
$courseid = optional_param('id', 0, PARAM_INT);

if ($cmid) {
    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'page');
    require_login($course, false, $cm);
    $context = context_module::instance($cm->id);
    require_capability('local/bookhighlights:viewall', $context);
    if (!book::is_book_cm($cm)) {
        throw new moodle_exception('notabookpage', 'local_bookhighlights');
    }
    $url = new moodle_url('/local/bookhighlights/report.php', ['cmid' => $cm->id]);
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('incourse');
    $title = get_string('classhighlightsfor', 'local_bookhighlights', format_string($cm->name));
    $PAGE->set_title($title);
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->navbar->add(get_string('classhighlights', 'local_bookhighlights'));
    $groupid = (int)groups_get_course_group($course, true);

    $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
    $content = file_rewrite_pluginfile_urls(
        $page->content,
        'pluginfile.php',
        $context->id,
        'mod_page',
        'content',
        $page->revision
    );
    $content = format_text($content, $page->contentformat, ['noclean' => true, 'context' => $context]);

    $PAGE->requires->js_call_amd('local_bookhighlights/report', 'init', [(int)$cm->id, $groupid]);
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/mod/page/view.php', ['id' => $cm->id]),
            get_string('backtopage', 'local_bookhighlights')
        ) . ' · ' .
        html_writer::link(
            new moodle_url('/local/bookhighlights/report.php', ['id' => $course->id]),
            get_string('allbookpages', 'local_bookhighlights')
        ),
        'mb-2'
    );
    groups_print_course_menu($course, $url);
    echo html_writer::start_div('fbh-report');
    echo html_writer::div($content, 'fbh-report-main');
    echo html_writer::start_tag('aside', ['class' => 'fbh-report-side']);
    echo html_writer::div('', 'fbh-summary');
    echo html_writer::label(get_string('showstudent', 'local_bookhighlights'), 'fbh-student', true, ['class' => 'mt-2']);
    echo html_writer::select([], 'student', '', false, ['id' => 'fbh-student', 'class' => 'fbh-student form-select']);
    echo html_writer::div('', 'fbh-detail', ['hidden' => 'hidden']);
    echo html_writer::tag('h4', '', ['class' => 'fbh-mosthead']);
    echo html_writer::tag('p', '', ['class' => 'fbh-clickhint fbh-muted']);
    echo html_writer::div('', 'fbh-passages');
    echo html_writer::end_tag('aside');
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

// Course list of book pages.
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/bookhighlights:viewall', $context);
$url = new moodle_url('/local/bookhighlights/report.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('classhighlights', 'local_bookhighlights'));
$PAGE->set_heading(format_string($course->fullname));

$books = book::book_page_instances($course->id);
$notelen = $DB->sql_length('note');
$counts = $DB->get_records_sql("SELECT cmid, COUNT(DISTINCT userid) AS students, COUNT(1) AS highlights,
                                       SUM(CASE WHEN note IS NOT NULL AND $notelen > 0 THEN 1 ELSE 0 END) AS notes
                                  FROM {local_bookhighlights}
                                 WHERE courseid = :course
                              GROUP BY cmid", ['course' => $course->id]);

$table = new html_table();
$table->head = [get_string('section'), get_string('bookpage', 'local_bookhighlights'),
    get_string('students'), get_string('highlights', 'local_bookhighlights'), get_string('notes', 'local_bookhighlights')];
$table->attributes['class'] = 'generaltable';
$modinfo = get_fast_modinfo($course);
foreach ($modinfo->get_cms() as $cm) {
    if ($cm->modname !== 'page' || empty($books[$cm->instance]) || !$cm->uservisible) {
        continue;
    }
    $c = $counts[$cm->id] ?? null;
    $table->data[] = [
        get_section_name($course, $cm->sectionnum),
        html_writer::link(
            new moodle_url('/local/bookhighlights/report.php', ['cmid' => $cm->id]),
            format_string($cm->name)
        ),
        $c ? (int)$c->students : 0,
        $c ? (int)$c->highlights : 0,
        $c ? (int)$c->notes : 0,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('classhighlights', 'local_bookhighlights'));
if (empty($table->data)) {
    echo $OUTPUT->notification(get_string('nobookpages', 'local_bookhighlights'), 'info');
} else {
    echo html_writer::tag('p', get_string('reportintro', 'local_bookhighlights'));
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
