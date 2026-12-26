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

namespace local_bookhighlights\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: students' highlights and notes on book pages.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_bookhighlights', [
            'userid' => 'privacy:metadata:userid',
            'quote' => 'privacy:metadata:quote',
            'colour' => 'privacy:metadata:colour',
            'note' => 'privacy:metadata:note',
            'timecreated' => 'privacy:metadata:timecreated',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:table');
        return $collection;
    }

    /**
     * Contexts (book page modules) where the user has highlights.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT ctx.id
                                FROM {local_bookhighlights} h
                                JOIN {context} ctx ON ctx.instanceid = h.cmid AND ctx.contextlevel = :lvl
                               WHERE h.userid = :userid",
            ['lvl' => CONTEXT_MODULE, 'userid' => $userid]
        );
        return $list;
    }

    /**
     * Users with highlights in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_bookhighlights} WHERE cmid = :cmid',
            ['cmid' => $context->instanceid]
        );
    }

    /**
     * Export the user's highlights.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_MODULE) {
                continue;
            }
            $recs = $DB->get_records(
                'local_bookhighlights',
                ['cmid' => $context->instanceid, 'userid' => $userid],
                'pos, id'
            );
            if (!$recs) {
                continue;
            }
            $data = [];
            foreach ($recs as $r) {
                $data[] = (object)[
                    'quote' => $r->quote,
                    'colour' => $r->colour,
                    'note' => $r->note,
                    'timecreated' => transform::datetime($r->timecreated),
                    'timemodified' => transform::datetime($r->timemodified),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_bookhighlights')],
                (object)['highlights' => $data]
            );
        }
    }

    /**
     * Delete everyone's highlights in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $DB->delete_records('local_bookhighlights', ['cmid' => $context->instanceid]);
        }
    }

    /**
     * Delete one user's highlights in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $DB->delete_records('local_bookhighlights', ['cmid' => $context->instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete several users' highlights in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['cmid'] = $context->instanceid;
        $DB->delete_records_select('local_bookhighlights', "cmid = :cmid AND userid $insql", $params);
    }
}
