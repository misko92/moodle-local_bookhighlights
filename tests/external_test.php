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

namespace local_bookhighlights;

use core_external\external_api;
use local_bookhighlights\external\delete_highlight;
use local_bookhighlights\external\get_class_highlights;
use local_bookhighlights\external\get_highlights;
use local_bookhighlights\external\save_highlight;

/**
 * Tests for the web services.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_bookhighlights\external\save_highlight
 * @covers     \local_bookhighlights\external\get_highlights
 * @covers     \local_bookhighlights\external\delete_highlight
 * @covers     \local_bookhighlights\external\get_class_highlights
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $book;
    /** @var \stdClass */
    private $plain;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->book = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
            'content' => '<div class="fhb"><div class="fhb-body"><p>A solid has a definite shape.</p></div></div>']);
        $this->plain = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
            'content' => '<p>Just a page.</p>']);
    }

    /**
     * Save a new highlight as the current user.
     *
     * @param array $extra
     * @return int
     */
    private function add(array $extra = []): int {
        $res = save_highlight::execute(...array_values(array_merge(['cmid' => $this->book->cmid, 'id' => 0,
            'colour' => 'yellow', 'note' => '', 'quote' => 'definite shape', 'prefix' => 'A solid has a ',
            'suffix' => '.', 'pos' => 14], $extra)));
        return external_api::clean_returnvalue(save_highlight::execute_returns(), $res)['id'];
    }

    public function test_create_read_update_delete(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);

        $id = $this->add(['note' => '  remember <b>this</b>  ']);
        $res = external_api::clean_returnvalue(
            get_highlights::execute_returns(),
            get_highlights::execute($this->book->cmid)
        );
        $this->assertCount(1, $res['highlights']);
        $h = $res['highlights'][0];
        $this->assertSame('definite shape', $h['quote']);
        $this->assertSame('remember <b>this</b>', $h['note']); // Stored as plain text, trimmed.

        save_highlight::execute($this->book->cmid, $id, 'green', 'changed');
        $h = get_highlights::execute($this->book->cmid)['highlights'][0];
        $this->assertSame('green', $h['colour']);
        $this->assertSame('changed', $h['note']);
        $this->assertSame('definite shape', $h['quote']); // Quote is not changed by an update.

        delete_highlight::execute($this->book->cmid, $id);
        $this->assertCount(0, get_highlights::execute($this->book->cmid)['highlights']);
    }

    public function test_bad_colour_rejected(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\invalid_parameter_exception::class);
        $this->add(['colour' => 'purple']);
    }

    public function test_not_a_book_page(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\moodle_exception::class);
        get_highlights::execute($this->plain->cmid);
    }

    public function test_not_enrolled(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        get_highlights::execute($this->book->cmid);
    }

    public function test_cannot_touch_someone_elses(): void {
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($a);
        $id = $this->add();
        $this->setUser($b);
        $this->assertCount(0, get_highlights::execute($this->book->cmid)['highlights']);
        try {
            save_highlight::execute($this->book->cmid, $id, 'pink', 'hacked');
            $this->fail('Updated another user\'s highlight');
        } catch (\dml_missing_record_exception $e) {
            $this->assertTrue(true);
        }
        $this->expectException(\dml_missing_record_exception::class);
        delete_highlight::execute($this->book->cmid, $id);
    }

    public function test_class_highlights_teacher_only(): void {
        $s = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => 'Ana']);
        $t = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($s);
        $this->add(['note' => 'why?']);

        $this->setUser($t);
        $res = external_api::clean_returnvalue(
            get_class_highlights::execute_returns(),
            get_class_highlights::execute($this->book->cmid)
        );
        $this->assertCount(1, $res['highlights']);
        $this->assertSame((int)$s->id, $res['highlights'][0]['userid']);
        $this->assertSame('why?', $res['highlights'][0]['note']);

        $this->setUser($s);
        $this->expectException(\required_capability_exception::class);
        get_class_highlights::execute($this->book->cmid);
    }

    public function test_class_highlights_separate_groups(): void {
        global $DB;
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        $DB->set_field('course', 'groupmodeforce', 1, ['id' => $this->course->id]);
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $s1 = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $s2 = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $t = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher'); // Non-editing: no accessallgroups.
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $s1->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $s2->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $t->id]);
        foreach ([$s1, $s2] as $s) {
            $this->setUser($s);
            $this->add();
        }
        $this->setUser($t);
        $res = get_class_highlights::execute($this->book->cmid);
        $this->assertSame([(int)$s1->id], array_column($res['highlights'], 'userid'));
        $this->expectException(\required_capability_exception::class);
        get_class_highlights::execute($this->book->cmid, $g2->id);
    }

    public function test_module_delete_cleans_up(): void {
        global $DB;
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->add();
        $this->setAdminUser();
        (new \core_courseformat\local\cmactions($this->course))->delete((int)$this->book->cmid);
        $this->assertSame(0, $DB->count_records('local_bookhighlights'));
    }

    public function test_user_delete_cleans_up(): void {
        global $DB;
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $this->add();
        $this->setAdminUser();
        delete_user($student);
        $this->assertSame(0, $DB->count_records('local_bookhighlights'));
    }
}
