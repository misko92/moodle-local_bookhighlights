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

use cm_info;
use stdClass;

/**
 * Helpers: which Page activities are "book pages", and highlight storage.
 *
 * A book page is a Page whose content was generated from a Google Doc book section
 * (it carries the wrapper class="fhb"). Highlighting is offered on those pages only.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book {
    /** @var string Marker every generated book page carries. */
    const MARKER = 'class="fhb"';

    /** @var string[] Allowed highlight colours. */
    const COLOURS = ['yellow', 'green', 'blue', 'pink'];

    /** @var int Longest quote stored (characters). */
    const MAXQUOTE = 3000;

    /** @var int Longest note stored (characters). */
    const MAXNOTE = 4000;

    /** @var int Context kept on each side of a quote (characters). */
    const MAXCONTEXT = 64;

    /**
     * Is this course module a book page?
     *
     * @param cm_info|stdClass $cm
     * @return bool
     */
    public static function is_book_cm($cm): bool {
        global $DB;
        $modname = $cm->modname ?? $DB->get_field('modules', 'name', ['id' => $cm->module]);
        if ($modname !== 'page') {
            return false;
        }
        $content = (string)$DB->get_field('page', 'content', ['id' => $cm->instance]);
        return strpos($content, self::MARKER) !== false;
    }

    /**
     * Ids of the book page course modules in a course (in no particular order).
     *
     * @param int $courseid
     * @return int[] page instance id => true
     */
    public static function book_page_instances(int $courseid): array {
        global $DB;
        $like = $DB->sql_like('content', ':marker');
        $ids = $DB->get_fieldset_select(
            'page',
            'id',
            "course = :course AND $like",
            ['course' => $courseid, 'marker' => '%' . $DB->sql_like_escape(self::MARKER) . '%']
        );
        return array_fill_keys($ids, true);
    }

    /**
     * Get the course module and check it is a book page; throws otherwise.
     *
     * @param int $cmid
     * @return array [cm_info, stdClass course, \context_module]
     */
    public static function get_book_cm(int $cmid): array {
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'page');
        if (!self::is_book_cm($cm)) {
            throw new \moodle_exception('notabookpage', 'local_bookhighlights');
        }
        return [$cm, $course, \context_module::instance($cm->id)];
    }

    /**
     * Trim a string to at most $max characters (multibyte safe).
     *
     * @param string $s
     * @param int $max
     * @param bool $fromend Keep the end of the string instead of the start.
     * @return string
     */
    public static function clip(string $s, int $max, bool $fromend = false): string {
        if (\core_text::strlen($s) <= $max) {
            return $s;
        }
        return $fromend ? \core_text::substr($s, -$max) : \core_text::substr($s, 0, $max);
    }

    /**
     * Shape a DB record for the web services.
     *
     * @param stdClass $r
     * @return array
     */
    public static function export(stdClass $r): array {
        return [
            'id' => (int)$r->id,
            'colour' => $r->colour,
            'quote' => $r->quote,
            'prefix' => $r->prefix,
            'suffix' => $r->suffix,
            'pos' => (int)$r->pos,
            'note' => (string)$r->note,
            'timemodified' => (int)$r->timemodified,
        ];
    }

    /**
     * Web service return structure for one highlight.
     *
     * @return array of external_value
     */
    public static function structure(): array {
        return [
            'id' => new \core_external\external_value(PARAM_INT, 'Highlight id'),
            'colour' => new \core_external\external_value(PARAM_ALPHA, 'Colour'),
            'quote' => new \core_external\external_value(PARAM_RAW, 'Highlighted text'),
            'prefix' => new \core_external\external_value(PARAM_RAW, 'Text before'),
            'suffix' => new \core_external\external_value(PARAM_RAW, 'Text after'),
            'pos' => new \core_external\external_value(PARAM_INT, 'Position hint'),
            'note' => new \core_external\external_value(PARAM_RAW, 'Note (plain text)'),
            'timemodified' => new \core_external\external_value(PARAM_INT, 'Last change'),
        ];
    }
}
