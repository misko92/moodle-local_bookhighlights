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

use local_bookhighlights\local\book_link;

/**
 * Tests for "read in the book" links.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_bookhighlights\local\book_link
 */
final class book_link_test extends \advanced_testcase {
    /**
     * ID numbers keep their dots; anything else is dropped.
     */
    public function test_targets_from_query(): void {
        $this->assertSame(['bk-chemab-6.4', 'bk-ap-7.2'], book_link::targets_from_query('b=bk-chemab-6.4&amp;b2=bk-ap-7.2'));
        $this->assertSame(['bk-ap-1.1'], book_link::targets_from_query('b=%3Cscript%3E&b2=bk-ap-1.1'));
        $this->assertSame([], book_link::targets_from_query('x=1'));
    }

    /**
     * Each user gets only the pages of courses they are in, and only pages they can see.
     */
    public function test_resolve_all(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $chem = $gen->create_course();
        $ap = $gen->create_course();
        $page = fn($course, $name, $idnumber, $extra = []) => $gen->create_module(
            'page',
            ['course' => $course->id, 'name' => $name, 'idnumber' => $idnumber] + $extra
        );
        $page($chem, 'Section 6.4: Double Replacement', 'bk-chemab-6.4');
        $page($ap, 'Section 7.2: Precipitation', 'bk-ap-7.2');
        $page($ap, 'Section 7.3: Hidden', 'bk-ap-7.3', ['visible' => 0]);
        $chemonly = $gen->create_and_enrol($chem, 'student');
        $both = $gen->create_and_enrol($chem, 'student');
        $gen->enrol_user($both->id, $ap->id, 'student');
        $targets = ['bk-chemab-6.4', 'bk-ap-7.2'];

        $this->setUser($chemonly);
        $got = book_link::resolve_all($targets);
        $this->assertCount(1, $got);
        $this->assertSame('Section 6.4: Double Replacement', $got[0]['name']);
        $this->assertSame([], book_link::resolve_all(['bk-ap-7.2']), 'not enrolled in the AP course');

        $this->setUser($both);
        $this->assertCount(2, book_link::resolve_all($targets));
        $this->assertSame([], book_link::resolve_all(['bk-ap-7.3']), 'hidden page');
        $this->assertSame([], book_link::resolve_all(['bk-none-1.1']));
    }

    /**
     * The filter writes the page name for one page, and removes the paragraph when there is none.
     *
     * @covers \filter_lecturelinks\text_filter
     */
    public function test_filter_paragraph(): void {
        if (!class_exists(\filter_lecturelinks\text_filter::class)) {
            $this->markTestSkipped('filter_lecturelinks is not installed');
        }
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $chem = $gen->create_course();
        $gen->create_module('page', ['course' => $chem->id, 'name' => 'Section 6.4: Double Replacement',
            'idnumber' => 'bk-chemab-6.4']);
        $text = '<p>A</p><p class="bk-review">📖 <strong>Read in the book:</strong> ' .
            '<a href="/local/bookhighlights/goto.php?b=bk-chemab-6.4" target="_blank">Section 6.4</a></p><p>B</p>';
        $filter = new \filter_lecturelinks\text_filter(\context_system::instance(), []);

        $this->setUser($gen->create_and_enrol($chem, 'student'));
        \filter_lecturelinks\text_filter::reset_cache();
        $this->assertStringContainsString('Section 6.4: Double Replacement</a>', $filter->filter($text));

        $this->setUser($gen->create_user());
        \filter_lecturelinks\text_filter::reset_cache();
        $this->assertSame('<p>A</p><p>B</p>', $filter->filter($text));
    }
}
