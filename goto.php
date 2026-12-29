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
 * Site-independent link to a book page: goto.php?b=<page ID number>[&b2=…][&b3=…], e.g. goto.php?b=bk-chemab-6.4.
 *
 * See \local_bookhighlights\local\book_link.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_bookhighlights\local\book_link;

$targets = book_link::targets_from_request();
if (!$targets) {
    throw new moodle_exception('invalidparameter', 'debug');
}

require_login(null, false);
$PAGE->set_url('/local/bookhighlights/goto.php', ['b' => $targets[0]]);
$PAGE->set_context(context_system::instance());

$choices = book_link::resolve_all($targets);
if (count($choices) === 1) {
    redirect($choices[0]['url']);
}

$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('gotobook', 'local_bookhighlights'));
echo $OUTPUT->header();
if ($choices) {
    // Several pages are open to this user (a teacher in both courses): let them pick.
    echo $OUTPUT->heading(get_string('gotochoose', 'local_bookhighlights'));
    $items = [];
    foreach ($choices as $c) {
        $items[] = html_writer::link($c['url'], $c['course'] . ': ' . $c['name']); // Both already formatted.
    }
    echo html_writer::alist($items);
} else {
    echo $OUTPUT->notification(get_string('gotonotfound', 'local_bookhighlights'), \core\output\notification::NOTIFY_INFO);
}
$back = get_local_referer(false);
echo $OUTPUT->continue_button($back ? new moodle_url($back) : new moodle_url('/my/'));
echo $OUTPUT->footer();
