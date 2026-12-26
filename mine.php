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
 * My highlights: every highlight and note the current user made in a course, by book page.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);

$url = new moodle_url('/local/bookhighlights/mine.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('allmyhighlights', 'local_bookhighlights'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('allmyhighlights', 'local_bookhighlights'));
$PAGE->requires->js_amd_inline("document.querySelectorAll('.fbh-print').forEach(" .
    "b => b.addEventListener('click', () => window.print()));");

$recs = $DB->get_records('local_bookhighlights', ['courseid' => $course->id, 'userid' => $USER->id], 'pos, id');
$bycm = [];
foreach ($recs as $r) {
    $bycm[$r->cmid][] = $r;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('allmyhighlights', 'local_bookhighlights'));
$modinfo = get_fast_modinfo($course);
$shown = 0;
$out = '';
foreach ($modinfo->get_cms() as $cm) {
    if (empty($bycm[$cm->id]) || !$cm->uservisible) {
        continue;
    }
    $out .= html_writer::start_div('fbh-minepage');
    $out .= html_writer::tag('h3', html_writer::link($cm->url, format_string($cm->name)), ['class' => 'fbh-minehead']);
    foreach ($bycm[$cm->id] as $r) {
        $shown++;
        $inner = html_writer::div(s($r->quote), 'fbh-quote');
        if (trim((string)$r->note) !== '') {
            $inner .= html_writer::div(s($r->note), 'fbh-cardnote');
        }
        $inner .= html_writer::link(
            new moodle_url('/mod/page/view.php', ['id' => $cm->id], 'fbh-' . $r->id),
            get_string('showinbook', 'local_bookhighlights'),
            ['class' => 'fbh-showin']
        );
        $out .= html_writer::div($inner, 'fbh-card fbh-c-' . s($r->colour));
    }
    $out .= html_writer::end_div();
}
if (!$shown) {
    echo $OUTPUT->notification(get_string('nohighlightsyetcourse', 'local_bookhighlights'), 'info');
} else {
    echo html_writer::div(html_writer::tag(
        'button',
        get_string('print', 'local_bookhighlights'),
        ['type' => 'button', 'class' => 'btn btn-secondary btn-sm fbh-print']
    ), 'mb-3 d-print-none');
    echo html_writer::div($out, 'fbh-mine');
}
echo $OUTPUT->footer();
