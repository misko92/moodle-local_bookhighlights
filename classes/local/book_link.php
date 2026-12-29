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

namespace local_bookhighlights\local;

use moodle_url;

/**
 * Site-independent "read in the book" links, e.g. from a quiz question's feedback.
 *
 * A link names book pages by their activity ID number, not by course module id, so the same question works on
 * every site and in course copies: /local/bookhighlights/goto.php?b=bk-chemab-6.4&b2=bk-ap-6.1 sends each user to
 * the first of those pages they can open. A question shared by two courses can name the page of each.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book_link {
    /** @var string[] The query parameters that can each name a page, in order of preference. */
    public const PARAMS = ['b', 'b2', 'b3'];

    /**
     * The page ID numbers named in the current request.
     *
     * @return string[]
     */
    public static function targets_from_request(): array {
        $out = [];
        foreach (self::PARAMS as $p) {
            $v = self::clean(optional_param($p, '', PARAM_RAW_TRIMMED));
            if ($v !== '') {
                $out[] = $v;
            }
        }
        return $out;
    }

    /**
     * A page ID number from a link, or '' when it is not one (letters, digits, '_', '-' and '.', e.g. bk-chemab-6.4).
     *
     * @param string $value
     * @return string
     */
    public static function clean(string $value): string {
        $value = trim($value);
        return preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $value) ? $value : '';
    }

    /**
     * The page ID numbers named in a link's query string.
     *
     * @param string $query the query string as it appears in an href (may contain &amp;)
     * @return string[]
     */
    public static function targets_from_query(string $query): array {
        parse_str(html_entity_decode($query, ENT_QUOTES | ENT_HTML5), $params);
        $out = [];
        foreach (self::PARAMS as $p) {
            $v = self::clean((string)($params[$p] ?? ''));
            if ($v !== '') {
                $out[] = $v;
            }
        }
        return $out;
    }

    /**
     * Every named page the current user can open, at most one per ID number (the first course they can open it in).
     *
     * @param string[] $idnumbers page activity ID numbers
     * @return array[] each ['url' => moodle_url, 'name' => formatted page name, 'course' => formatted course name]
     */
    public static function resolve_all(array $idnumbers): array {
        global $DB;
        $out = [];
        $sql = "SELECT cm.id, cm.course
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'page'
                 WHERE cm.idnumber = :idnumber AND cm.deletioninprogress = 0
              ORDER BY cm.id";
        foreach (array_unique($idnumbers) as $idnumber) {
            foreach ($DB->get_records_sql($sql, ['idnumber' => $idnumber]) as $record) {
                $course = get_course($record->course);
                if (!can_access_course($course, null, '', true)) {
                    continue; // Not enrolled there: uservisible alone does not check that.
                }
                $cm = get_fast_modinfo($course)->get_cm($record->id);
                if ($cm->uservisible) {
                    $out[] = [
                        'url' => new moodle_url('/mod/page/view.php', ['id' => $cm->id]),
                        'name' => $cm->get_formatted_name(),
                        'course' => format_string($course->fullname),
                    ];
                    break;
                }
            }
        }
        return $out;
    }
}
