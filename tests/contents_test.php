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

use local_bookhighlights\local\contents;

/**
 * Tests for the book menu.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_bookhighlights\local\contents
 */
final class contents_test extends \advanced_testcase {
    /**
     * Book pages are listed in course order by section, other pages and hidden ones left out.
     */
    public function test_menu(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['numsections' => 2]);
        $book = '<div class="fhb"><div class="fhb-body"><p>Text.</p></div></div>';
        $mk = fn($name, $section, $extra = []) => $gen->create_module('page', ['course' => $course->id,
            'name' => $name, 'section' => $section, 'content' => $book] + $extra);
        $b11 = $mk('Section 1.1: Classification of Matter', 1);
        $gen->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Plain', 'content' => '<p>x</p>']);
        $b12 = $mk('Section 1.2: Properties', 1);
        $mk('Section 2.1: Hidden', 2, ['visible' => 0]);
        $b21 = $mk('Book 2.2: Atoms', 2);

        $student = $gen->create_and_enrol($course, 'student');
        $this->setUser($student);
        $cm = get_fast_modinfo($course)->get_cm($b12->cmid);

        $groups = contents::groups($cm);
        $this->assertCount(2, $groups);
        $this->assertTrue($groups[0]['current']);
        $this->assertFalse($groups[1]['current']);
        $this->assertEquals([$b11->cmid, $b12->cmid], array_map(fn($c) => $c->id, $groups[0]['items']));
        $this->assertEquals([$b21->cmid], array_map(fn($c) => $c->id, $groups[1]['items']));
        $this->assertEquals(['1.1', 'Classification of Matter'], contents::label($groups[0]['items'][0]));

        $html = contents::html($cm);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('rel="prev"', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringNotContainsString('Hidden', $html);
        $this->assertStringNotContainsString('Plain', $html);

        // The last page has no next link.
        $html = contents::html(get_fast_modinfo($course)->get_cm($b21->cmid));
        $this->assertStringNotContainsString('rel="next"', $html);
    }

    /**
     * No menu when the course has only one book page.
     */
    public function test_single_page(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $p = $gen->create_module('page', ['course' => $course->id,
            'content' => '<div class="fhb"><div class="fhb-body"><p>Text.</p></div></div>']);
        $this->setAdminUser();
        $this->assertSame('', contents::html(get_fast_modinfo($course)->get_cm($p->cmid)));
    }
}
