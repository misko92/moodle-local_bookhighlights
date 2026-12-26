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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Privacy provider tests.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_bookhighlights\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Insert a highlight directly.
     *
     * @param int $userid
     * @param \stdClass $cm module record from the generator
     * @param string $note
     */
    private function add(int $userid, \stdClass $cm, string $note = ''): void {
        global $DB;
        $DB->insert_record('local_bookhighlights', ['userid' => $userid, 'courseid' => $cm->course, 'cmid' => $cm->cmid,
            'colour' => 'yellow', 'quote' => 'some text', 'prefix' => '', 'suffix' => '', 'pos' => 0, 'note' => $note,
            'timecreated' => time(), 'timemodified' => time()]);
    }

    public function test_everything(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $p1 = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $p2 = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $u1 = $this->getDataGenerator()->create_user();
        $u2 = $this->getDataGenerator()->create_user();
        $this->add($u1->id, $p1, 'my note');
        $this->add($u1->id, $p2);
        $this->add($u2->id, $p1);
        $c1 = \context_module::instance($p1->cmid);
        $c2 = \context_module::instance($p2->cmid);

        $ids = provider::get_contexts_for_userid($u1->id)->get_contextids();
        sort($ids);
        $this->assertEquals([$c1->id, $c2->id], $ids);

        $ul = new userlist($c1, 'local_bookhighlights');
        provider::get_users_in_context($ul);
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], $ul->get_userids());

        $this->export_context_data_for_user($u1->id, $c1, 'local_bookhighlights');
        $data = writer::with_context($c1)->get_data([get_string('pluginname', 'local_bookhighlights')]);
        $this->assertSame('my note', $data->highlights[0]->note);

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_bookhighlights', [$c1->id]));
        $this->assertSame(1, $DB->count_records('local_bookhighlights', ['userid' => $u1->id]));

        provider::delete_data_for_users(new approved_userlist($c1, 'local_bookhighlights', [$u2->id]));
        $this->assertSame(0, $DB->count_records('local_bookhighlights', ['cmid' => $p1->cmid]));

        provider::delete_data_for_all_users_in_context($c2);
        $this->assertSame(0, $DB->count_records('local_bookhighlights'));
    }
}
