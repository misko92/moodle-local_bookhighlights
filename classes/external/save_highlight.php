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

namespace local_bookhighlights\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_bookhighlights\local\book;

/**
 * Create a highlight (id = 0), or change the colour/note of one of your own.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_highlight extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book page'),
            'id' => new external_value(PARAM_INT, 'Highlight id; 0 creates a new one', VALUE_DEFAULT, 0),
            'colour' => new external_value(PARAM_ALPHA, 'Colour', VALUE_DEFAULT, 'yellow'),
            'note' => new external_value(PARAM_RAW, 'Note (plain text)', VALUE_DEFAULT, ''),
            'quote' => new external_value(PARAM_RAW, 'Highlighted text (new highlights only)', VALUE_DEFAULT, ''),
            'prefix' => new external_value(PARAM_RAW, 'Text before (new highlights only)', VALUE_DEFAULT, ''),
            'suffix' => new external_value(PARAM_RAW, 'Text after (new highlights only)', VALUE_DEFAULT, ''),
            'pos' => new external_value(PARAM_INT, 'Position hint (new highlights only)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid
     * @param int $id
     * @param string $colour
     * @param string $note
     * @param string $quote
     * @param string $prefix
     * @param string $suffix
     * @param int $pos
     * @return array
     */
    public static function execute(
        int $cmid,
        int $id = 0,
        string $colour = 'yellow',
        string $note = '',
        string $quote = '',
        string $prefix = '',
        string $suffix = '',
        int $pos = 0
    ): array {
        global $DB, $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact(
            'cmid',
            'id',
            'colour',
            'note',
            'quote',
            'prefix',
            'suffix',
            'pos'
        ));
        [$cm, $course, $context] = book::get_book_cm($p['cmid']);
        self::validate_context($context);
        require_capability('local/bookhighlights:highlight', $context);

        if (!in_array($p['colour'], book::COLOURS, true)) {
            throw new \invalid_parameter_exception('Unknown colour');
        }
        $note = book::clip(trim($p['note']), book::MAXNOTE); // Plain text; always escaped on output.
        $now = time();

        if ($p['id']) {
            $rec = $DB->get_record(
                'local_bookhighlights',
                ['id' => $p['id'], 'cmid' => $cm->id, 'userid' => $USER->id],
                '*',
                MUST_EXIST
            );
            $DB->update_record('local_bookhighlights', (object)[
                'id' => $rec->id, 'colour' => $p['colour'], 'note' => $note, 'timemodified' => $now,
            ]);
            return ['id' => (int)$rec->id];
        }

        $quote = book::clip(trim($p['quote']), book::MAXQUOTE);
        if ($quote === '') {
            throw new \invalid_parameter_exception('Empty highlight');
        }
        $id = $DB->insert_record('local_bookhighlights', (object)[
            'userid' => $USER->id,
            'courseid' => $course->id,
            'cmid' => $cm->id,
            'colour' => $p['colour'],
            'quote' => $quote,
            'prefix' => book::clip($p['prefix'], book::MAXCONTEXT, true),
            'suffix' => book::clip($p['suffix'], book::MAXCONTEXT),
            'pos' => max(0, $p['pos']),
            'note' => $note,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        return ['id' => (int)$id];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Highlight id'),
        ]);
    }
}
