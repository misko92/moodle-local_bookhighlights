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
 * Delete one of your own highlights.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_highlight extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book page'),
            'id' => new external_value(PARAM_INT, 'Highlight id'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid
     * @param int $id
     * @return array
     */
    public static function execute(int $cmid, int $id): array {
        global $DB, $USER;
        $p = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'id' => $id]);
        [$cm, , $context] = book::get_book_cm($p['cmid']);
        self::validate_context($context);
        require_capability('local/bookhighlights:highlight', $context);
        $DB->get_record(
            'local_bookhighlights',
            ['id' => $p['id'], 'cmid' => $cm->id, 'userid' => $USER->id],
            'id',
            MUST_EXIST
        );
        $DB->delete_records('local_bookhighlights', ['id' => $p['id']]);
        return ['success' => true];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Deleted'),
        ]);
    }
}
