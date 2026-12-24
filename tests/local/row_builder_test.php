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

/**
 * Tests for row selection.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * Tests for the row builder.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_assessmentsummary\local\row_builder
 * @covers     \block_assessmentsummary\local\row
 */
final class row_builder_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;
    /** @var \stdClass Student. */
    private $student;
    /** @var \stdClass Teacher. */
    private $teacher;
    /** @var \stdClass Quiz 1 assign. */
    private $quiz;
    /** @var \stdClass Project report assign. */
    private $project;
    /** @var \grade_item Quiz 1 item. */
    private $quizitem;
    /** @var \grade_item Project item. */
    private $projectitem;
    /** @var \grade_item Final exam manual item. */
    private $examitem;

    /**
     * Create the course fixture.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->student = $gen->create_and_enrol($this->course, 'student');
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->quiz = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Quiz 1']);
        $this->project = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Project report']);
        $this->quizitem = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $this->quiz->id]);
        $this->projectitem = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $this->project->id]);
        $this->examitem = $this->manual_item('Final exam');
    }

    /**
     * Create a manual grade item.
     *
     * @param string $name Item name.
     * @param array $extra Extra properties.
     * @return \grade_item
     */
    private function manual_item(string $name, array $extra = []): \grade_item {
        $item = new \grade_item(array_merge([
            'courseid' => $this->course->id,
            'itemtype' => 'manual',
            'itemname' => $name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => 100,
        ], $extra), false);
        $item->insert();
        return $item;
    }

    /**
     * Names of the rows for a user.
     *
     * @param \stdClass $user User.
     * @param array $excluded Excluded item ids.
     * @return string[]
     */
    private function names(\stdClass $user, array $excluded = []): array {
        $rows = (new row_builder($this->course, $user->id, $excluded))->select_rows();
        return array_map(fn($r) => $r->name, $rows);
    }

    /**
     * Only mod and manual gradable items are rows.
     */
    public function test_rows_are_mod_and_manual_items_only(): void {
        $this->assertSame(['Quiz 1', 'Project report', 'Final exam'], $this->names($this->student));

        $outcome = $this->getDataGenerator()->create_grade_outcome(['courseid' => $this->course->id,
            'shortname' => 'o1', 'fullname' => 'Outcome one', 'scaleid' => $this->getDataGenerator()->create_scale()->id]);
        $this->manual_item('Outcome item', ['outcomeid' => $outcome->id]);
        $this->manual_item('Text item', ['gradetype' => GRADE_TYPE_TEXT]);
        $this->manual_item('None item', ['gradetype' => GRADE_TYPE_NONE]);
        $names = $this->names($this->student);
        $this->assertSame(['Quiz 1', 'Project report', 'Final exam'], $names);

        $scale = $this->getDataGenerator()->create_scale();
        $this->manual_item('Scale item', ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => $scale->id]);
        $this->assertSame(['Quiz 1', 'Project report', 'Final exam', 'Scale item'], $this->names($this->student));
    }

    /**
     * Excluded ids are left out; unknown ids are ignored.
     */
    public function test_excluded_items_left_out(): void {
        $this->assertCount(2, $this->names($this->student, [$this->projectitem->id]));
        $this->assertCount(3, $this->names($this->student, [999999]));
        $this->assertCount(2, $this->names($this->teacher, [$this->projectitem->id]));
    }

    /**
     * A hidden item is hidden from students but shown, flagged, to teachers.
     */
    public function test_hidden_item_left_out_for_student_shown_to_teacher(): void {
        $this->examitem->set_hidden(1);
        $this->assertNotContains('Final exam', $this->names($this->student));
        $rows = (new row_builder($this->course, $this->teacher->id, []))->select_rows();
        $this->assertCount(3, $rows);
        $byname = array_column($rows, null, 'name');
        $this->assertTrue($byname['Final exam']->hiddenfromstudents);
        $this->assertFalse($byname['Quiz 1']->hiddenfromstudents);
    }

    /**
     * Hidden until a future time is hidden; a past time is visible.
     */
    public function test_hidden_until_future_left_out(): void {
        $this->examitem->set_hidden(time() + DAYSECS);
        $this->assertNotContains('Final exam', $this->names($this->student));
        $this->examitem->set_hidden(time() - DAYSECS);
        $this->assertContains('Final exam', $this->names($this->student));
    }

    /**
     * Items in a hidden category, or one of its descendants, are left out.
     */
    public function test_item_in_hidden_category_left_out(): void {
        $parent = new \grade_category(['courseid' => $this->course->id, 'fullname' => 'Parent'], false);
        $parent->insert();
        $child = new \grade_category(['courseid' => $this->course->id, 'fullname' => 'Child',
            'parent' => $parent->id], false);
        $child->insert();
        $this->examitem->set_parent($parent->id);
        $this->quizitem->set_parent($child->id);
        $parent->load_grade_item()->set_hidden(1);
        $this->assertSame(['Project report'], $this->names($this->student));
        $this->assertCount(3, $this->names($this->teacher));
    }

    /**
     * An activity hidden from the course page is left out for students.
     */
    public function test_activity_not_on_course_page_left_out(): void {
        set_coursemodule_visible($this->quiz->cmid, 0);
        $this->assertNotContains('Quiz 1', $this->names($this->student));
        $this->assertContains('Quiz 1', $this->names($this->teacher));
    }

    /**
     * Restricted activities show unlinked when greyed out, or vanish.
     */
    public function test_restricted_activity_shown_unlinked(): void {
        global $DB;
        foreach ([true, false] as $show) {
            $json = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => time() + YEARSECS]],
                'showc' => [$show]]);
            $DB->set_field('course_modules', 'availability', $json, ['id' => $this->quiz->cmid]);
            rebuild_course_cache($this->course->id, true);
            $rows = (new row_builder($this->course, $this->student->id, []))->select_rows();
            $byname = array_column($rows, null, 'name');
            if ($show) {
                $this->assertArrayHasKey('Quiz 1', $byname);
                $this->assertNull($byname['Quiz 1']->url);
            } else {
                $this->assertArrayNotHasKey('Quiz 1', $byname);
            }
        }
    }

    /**
     * A module being deleted is not a row.
     */
    public function test_missing_or_deleting_cm_not_a_row(): void {
        global $DB;
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $this->assertNotContains('Quiz 1', $this->names($this->teacher));
        $this->assertNotContains('Quiz 1', $this->names($this->student));
    }

    /**
     * Manual items have no link and no course module.
     */
    public function test_manual_item_has_no_url(): void {
        $rows = (new row_builder($this->course, $this->student->id, []))->select_rows();
        $byname = array_column($rows, null, 'name');
        $this->assertNull($byname['Final exam']->url);
        $this->assertNull($byname['Final exam']->cm);
        $this->assertNotNull($byname['Quiz 1']->url);
    }

    /**
     * Left-out items in a category are reported for students only.
     */
    public function test_has_left_out_items_in_category(): void {
        $cat = new \grade_category(['courseid' => $this->course->id, 'fullname' => 'C'], false);
        $cat->insert();
        $this->quizitem->set_parent($cat->id);
        $this->projectitem->set_parent($cat->id);
        $this->projectitem->set_hidden(1);
        $this->assertTrue((new row_builder($this->course, $this->student->id, []))
            ->has_left_out_items_in_category($cat->id));
        $this->assertFalse((new row_builder($this->course, $this->teacher->id, []))
            ->has_left_out_items_in_category($cat->id));
    }
}
