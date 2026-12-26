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
 * Web service (AJAX) functions.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_bookhighlights_get_highlights' => [
        'classname' => \local_bookhighlights\external\get_highlights::class,
        'description' => 'Get the current user\'s highlights on a book page.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/bookhighlights:highlight',
    ],
    'local_bookhighlights_save_highlight' => [
        'classname' => \local_bookhighlights\external\save_highlight::class,
        'description' => 'Create a highlight, or change the colour/note of one of your own.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/bookhighlights:highlight',
    ],
    'local_bookhighlights_delete_highlight' => [
        'classname' => \local_bookhighlights\external\delete_highlight::class,
        'description' => 'Delete one of your own highlights.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/bookhighlights:highlight',
    ],
    'local_bookhighlights_get_class_highlights' => [
        'classname' => \local_bookhighlights\external\get_class_highlights::class,
        'description' => 'Get all students\' highlights on a book page (teachers).',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/bookhighlights:viewall',
    ],
];
