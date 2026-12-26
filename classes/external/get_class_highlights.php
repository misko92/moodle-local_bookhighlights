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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_bookhighlights\local\book;

/**
 * All students' highlights on a book page, for the class highlights report.
 *
 * Respects groups: with separate groups and no accessallgroups, only the teacher's groups.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_class_highlights extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book page'),
            'groupid' => new external_value(PARAM_INT, 'Group id; 0 = all you can see', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid
     * @param int $groupid
     * @return array
     */
    public static function execute(int $cmid, int $groupid = 0): array {
        global $DB;
        $p = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'groupid' => $groupid]);
        [$cm, $course, $context] = book::get_book_cm($p['cmid']);
        self::validate_context($context);
        require_capability('local/bookhighlights:viewall', $context);

        // Who may this teacher see?
        $userids = null;
        $allgroups = has_capability('moodle/site:accessallgroups', $context);
        $groupmode = groups_get_course_groupmode($course);
        if ($p['groupid']) {
            if (!$allgroups && $groupmode == SEPARATEGROUPS && !groups_is_member($p['groupid'])) {
                throw new \required_capability_exception($context, 'moodle/site:accessallgroups', 'nopermissions', '');
            }
            $userids = array_keys(groups_get_members($p['groupid'], 'u.id'));
        } else if (!$allgroups && $groupmode == SEPARATEGROUPS) {
            $userids = [];
            foreach (groups_get_all_groups($course->id, $GLOBALS['USER']->id) as $g) {
                $userids = array_merge($userids, array_keys(groups_get_members($g->id, 'u.id')));
            }
        }

        $params = ['cmid' => $cm->id];
        $where = 'h.cmid = :cmid';
        if ($userids !== null) {
            if (!$userids) {
                return ['highlights' => []];
            }
            [$insql, $inparams] = $DB->get_in_or_equal(array_unique($userids), SQL_PARAMS_NAMED);
            $where .= " AND h.userid $insql";
            $params += $inparams;
        }
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $recs = $DB->get_records_sql("SELECT h.*, $namefields
                                        FROM {local_bookhighlights} h
                                        JOIN {user} u ON u.id = h.userid AND u.deleted = 0
                                       WHERE $where
                                    ORDER BY h.pos, h.id", $params);
        $out = [];
        foreach ($recs as $r) {
            $out[] = book::export($r) + ['userid' => (int)$r->userid, 'fullname' => fullname($r)];
        }
        return ['highlights' => $out];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'highlights' => new external_multiple_structure(new external_single_structure(book::structure() + [
                'userid' => new external_value(PARAM_INT, 'Student id'),
                'fullname' => new external_value(PARAM_TEXT, 'Student name'),
            ])),
        ]);
    }
}
