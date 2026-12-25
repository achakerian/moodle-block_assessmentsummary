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
 * @covers     \block_assessmentsummary\local\summary
 * @covers     \block_assessmentsummary\output\summary_block
 */
final class row_builder_test extends \advanced_testcase {
    /** @var int A fixed base timestamp well in the future. */
    private const BASE = 2000000000;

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
     * Teachers see a "hidden from students" flag on activities students cannot see on the course page.
     */
    public function test_teacher_flags_activities_students_cannot_see(): void {
        global $DB;
        $flags = function (): array {
            $rows = (new row_builder($this->course, $this->teacher->id, []))->select_rows();
            return array_map(fn($r) => $r->hiddenfromstudents, array_column($rows, null, 'name'));
        };
        $this->assertFalse($flags()['Quiz 1']);

        // Hidden activity.
        set_coursemodule_visible($this->quiz->cmid, 0);
        $this->assertTrue($flags()['Quiz 1']);
        $this->assertFalse($flags()['Project report']);
        set_coursemodule_visible($this->quiz->cmid, 1);
        $this->assertFalse($flags()['Quiz 1']);

        // Hidden by the eye icon on the activity itself, grade item untouched.
        $DB->set_field('course_modules', 'visible', 0, ['id' => $this->project->cmid]);
        rebuild_course_cache($this->course->id, true);
        $this->assertTrue($flags()['Project report']);
        $DB->set_field('course_modules', 'visible', 1, ['id' => $this->project->cmid]);

        // Stealth: available by link, not on the course page.
        set_config('allowstealth', 1);
        $DB->set_field('course_modules', 'visibleoncoursepage', 0, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $this->assertTrue($flags()['Quiz 1']);
        $DB->set_field('course_modules', 'visibleoncoursepage', 1, ['id' => $this->quiz->cmid]);

        // A restriction that hides the activity entirely, and one that only greys it out.
        foreach ([[false, true], [true, false]] as [$show, $expected]) {
            $json = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => time() + YEARSECS]],
                'showc' => [$show]]);
            $DB->set_field('course_modules', 'availability', $json, ['id' => $this->quiz->cmid]);
            rebuild_course_cache($this->course->id, true);
            $this->assertSame($expected, $flags()['Quiz 1'], 'showc ' . var_export($show, true));
        }
    }

    /**
     * Students never get a row for an activity they cannot see, and visible ones are not flagged.
     */
    public function test_student_rows_unchanged_by_activity_flag(): void {
        set_coursemodule_visible($this->quiz->cmid, 0);
        $rows = (new row_builder($this->course, $this->student->id, []))->select_rows();
        $this->assertSame(['Project report', 'Final exam'], array_column($rows, 'name'));
        $this->assertSame([false, false], array_column($rows, 'hiddenfromstudents'));
    }

    /**
     * A hidden activity in a drop group triggers the teacher's drop-group line.
     */
    public function test_teacher_told_when_drop_group_has_hidden_activity(): void {
        [, $mods] = $this->drop_category();
        $this->assertNull($this->export_for($this->teacher, true)['whatifreason']);
        set_coursemodule_visible($mods['g2']->cmid, 0);
        $this->assertSame(
            get_string('whatifhiddenindrop', 'block_assessmentsummary'),
            $this->export_for($this->teacher, true)['whatifreason']
        );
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

    /**
     * A hidden item in a grandchild category counts as left out for the grandparent.
     */
    public function test_has_left_out_items_in_nested_category(): void {
        $grandparent = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $parent = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id,
            'parent' => $grandparent->id]);
        $child = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id,
            'parent' => $parent->id]);
        $this->quizitem->set_parent($grandparent->id);
        $this->examitem->set_parent($child->id);
        $builder = new row_builder($this->course, $this->student->id, []);
        $this->assertFalse($builder->has_left_out_items_in_category($grandparent->id));

        $this->examitem->set_hidden(1);
        $builder = new row_builder($this->course, $this->student->id, []);
        $this->assertTrue($builder->has_left_out_items_in_category($grandparent->id));
        $this->assertTrue($builder->has_left_out_items_in_category($child->id));
    }

    /**
     * An excluded item counts as left out, for teachers too.
     */
    public function test_has_left_out_items_in_category_excluded(): void {
        $cat = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $this->quizitem->set_parent($cat->id);
        $this->projectitem->set_parent($cat->id);
        foreach ([$this->student, $this->teacher] as $user) {
            $this->assertFalse((new row_builder($this->course, $user->id, []))
                ->has_left_out_items_in_category($cat->id));
            $this->assertTrue((new row_builder($this->course, $user->id, [$this->projectitem->id]))
                ->has_left_out_items_in_category($cat->id));
        }
    }

    /**
     * Turn activity dates on or off for the fixture course.
     *
     * @param bool $on Whether the course shows activity dates.
     */
    private function set_dates(bool $on): void {
        global $DB;
        $DB->set_field('course', 'showactivitydates', $on ? 1 : 0, ['id' => $this->course->id]);
    }

    /**
     * Set an assignment's due date.
     *
     * @param \stdClass $assign Assignment record.
     * @param int $time Due date.
     */
    private function set_due(\stdClass $assign, int $time): void {
        global $DB;
        $DB->set_field('assign', 'duedate', $time, ['id' => $assign->id]);
        rebuild_course_cache($this->course->id, true);
    }

    /**
     * Set the gradebook sort order of items directly, first to last.
     *
     * @param \grade_item[] $items Items in the wanted order.
     */
    private function set_sortorder(array $items): void {
        global $DB;
        $sortorder = 100;
        foreach ($items as $item) {
            $DB->set_field('grade_items', 'sortorder', $sortorder++, ['id' => $item->id]);
        }
    }

    /**
     * Make the course category Weighted mean of grades with the scope example weights 10, 40, 50.
     */
    private function scope_weights(): void {
        $category = \grade_category::fetch_course_category($this->course->id);
        $category->aggregation = GRADE_AGGREGATE_WEIGHTED_MEAN;
        $category->update();
        // Update the fixture objects themselves, so later changes through them keep the weights.
        foreach ([[$this->quizitem, 10], [$this->projectitem, 40], [$this->examitem, 50]] as [$item, $coef]) {
            $item->aggregationcoef = $coef;
            $item->update();
        }
    }

    /**
     * Add a Natural drop-lowest-1 category of three equal items (two dated assignments, one manual item).
     *
     * The course category becomes Weighted mean: Quiz 1 10, Project report 40, Final exam 20, the category 30.
     *
     * @return array [category id, group item names keyed 'g1' (manual), 'g2', 'g3', items keyed the same]
     */
    private function drop_category(): array {
        $this->scope_weights();
        $gen = $this->getDataGenerator();
        $catrecord = $gen->create_grade_category(['courseid' => $this->course->id, 'fullname' => 'Weekly tests',
            'aggregation' => GRADE_AGGREGATE_SUM, 'droplow' => 1]);
        $category = \grade_category::fetch(['id' => $catrecord->id]);
        $catitem = $category->load_grade_item();
        $catitem->aggregationcoef = 30;
        $catitem->update();
        $this->examitem->aggregationcoef = 20;
        $this->examitem->update();

        $g2 = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Test 2']);
        $g3 = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Test 3']);
        $items = ['g1' => $this->manual_item('Test 1')];
        foreach (['g2' => $g2, 'g3' => $g3] as $key => $assign) {
            $items[$key] = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
                'iteminstance' => $assign->id]);
        }
        foreach ($items as $item) {
            $item->set_parent($category->id);
        }
        return [(int) $category->id, ['g2' => $g2, 'g3' => $g3], $items];
    }

    /**
     * Build the summary for a user, as that user.
     *
     * @param \stdClass $user User.
     * @param array $excluded Excluded item ids.
     * @return summary
     */
    private function summary_for(\stdClass $user, array $excluded = []): summary {
        grade_regrade_final_grades($this->course->id);
        $this->setUser($user);
        $course = get_course($this->course->id);
        $builder = new row_builder($course, (int) $user->id, $excluded);
        return $builder->build(new weight_calculator((int) $course->id), new date_resolver($course, (int) $user->id));
    }

    /**
     * All rows of an export, in order, from its table body segments.
     *
     * @param array $export Template data.
     * @return array
     */
    private function flat_rows(array $export): array {
        $this->assertArrayNotHasKey('rows', $export);
        return array_merge(...array_column($export['segments'], 'rows'));
    }

    /**
     * Export a summary as the block would.
     *
     * @param summary $summary Summary.
     * @param bool $canmanage Whether the user manages grades.
     * @param array $settings Block settings to override.
     * @return array
     */
    private function export(summary $summary, bool $canmanage, array $settings = []): array {
        global $PAGE;
        $config = (object) array_merge(['title' => 'Assessments', 'showweights' => 1, 'showwhatif' => 1], $settings);
        $block = new \block_assessmentsummary\output\summary_block(
            $summary,
            $config,
            \context_course::instance($this->course->id),
            $canmanage
        );
        return $block->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * Export the block for a user.
     *
     * @param \stdClass $user User.
     * @param bool $canmanage Whether the user manages grades.
     * @return array
     */
    private function export_for(\stdClass $user, bool $canmanage = false): array {
        return $this->export($this->summary_for($user), $canmanage);
    }

    /**
     * Build a summary as the logged in user without regrading first.
     *
     * @param \stdClass $user User.
     * @param array $excluded Excluded item ids.
     * @return summary
     */
    private function summary_without_regrade(\stdClass $user, array $excluded = []): summary {
        $this->setUser($user);
        $course = get_course($this->course->id);
        return (new row_builder($course, (int) $user->id, $excluded))
            ->build(new weight_calculator((int) $course->id), new date_resolver($course, (int) $user->id));
    }

    /**
     * Names of a summary's rows, in order.
     *
     * @param summary $summary Summary.
     * @return string[]
     */
    private function summary_names(summary $summary): array {
        return array_map(fn($r) => $r->name, $summary->rows);
    }

    /**
     * Dates on: due date order, undated last, whatever the gradebook order.
     */
    public function test_build_orders_by_due_date_undated_last(): void {
        $this->set_dates(true);
        $this->set_due($this->quiz, self::BASE);
        $this->set_due($this->project, self::BASE + WEEKSECS);
        $this->set_sortorder([$this->examitem, $this->projectitem, $this->quizitem]);
        $summary = $this->summary_for($this->student);
        $this->assertTrue($summary->datesenabled);
        $this->assertSame(['Quiz 1', 'Project report', 'Final exam'], $this->summary_names($summary));
        $this->assertSame(self::BASE, $summary->rows[0]->duedate);
        $this->assertNull($summary->rows[2]->duedate);
    }

    /**
     * Dates off: gradebook order, and no dates read.
     */
    public function test_build_orders_by_sortorder_when_dates_disabled(): void {
        $this->set_dates(false);
        $this->set_due($this->quiz, self::BASE);
        $this->set_due($this->project, self::BASE + WEEKSECS);
        $this->set_sortorder([$this->examitem, $this->projectitem, $this->quizitem]);
        $summary = $this->summary_for($this->student);
        $this->assertFalse($summary->datesenabled);
        $this->assertSame(['Final exam', 'Project report', 'Quiz 1'], $this->summary_names($summary));
        foreach ($summary->rows as $row) {
            $this->assertNull($row->duedate);
        }
    }

    /**
     * A drop group sits at its earliest item's date, its items together in date order.
     */
    public function test_build_places_drop_group_at_earliest_date(): void {
        $this->set_dates(true);
        [$catid, $assigns, $items] = $this->drop_category();
        $this->set_due($this->quiz, self::BASE + 1 * DAYSECS);
        $this->set_due($assigns['g2'], self::BASE + 2 * DAYSECS);
        $this->set_due($this->project, self::BASE + 3 * DAYSECS);
        $this->set_due($assigns['g3'], self::BASE + 5 * DAYSECS);
        $summary = $this->summary_for($this->student);
        $this->assertSame(
            ['Quiz 1', 'Test 2', 'Test 3', 'Test 1', 'Project report', 'Final exam'],
            $this->summary_names($summary)
        );
        $this->assertSame([$catid], array_keys($summary->groups));
        $this->assertSame(1, $summary->groups[$catid]->droplow);
        $groupids = array_map(fn($r) => $r->dropgroupid, $summary->rows);
        $this->assertSame([null, $catid, $catid, $catid, null, null], $groupids);

        // Dates off: gradebook order, the group at its first item, its items together in gradebook order.
        $this->set_dates(false);
        $this->set_sortorder([$this->quizitem, $items['g2'], $this->projectitem, $items['g1'], $this->examitem,
            $items['g3']]);
        $this->assertSame(
            ['Quiz 1', 'Test 2', 'Test 1', 'Test 3', 'Project report', 'Final exam'],
            $this->summary_names($this->summary_for($this->student))
        );
    }

    /**
     * Any unknown weight means no What-If.
     */
    public function test_whatif_unavailable_when_any_weight_unknown(): void {
        $category = \grade_category::fetch_course_category($this->course->id);
        $category->aggregation = GRADE_AGGREGATE_MEAN;
        $category->update();
        $summary = $this->summary_for($this->student);
        $this->assertTrue($summary->hasunknownweights);
        $this->assertFalse($summary->whatifavailable);
        $this->assertSame('whatifunsupported', $summary->whatifreason);

        $this->scope_weights();
        $summary = $this->summary_for($this->student);
        $this->assertFalse($summary->hasunknownweights);
        $this->assertTrue($summary->whatifavailable);
        $this->assertNull($summary->whatifreason);
    }

    /**
     * A drop group missing an item for this user means no What-If for them.
     */
    public function test_whatif_unavailable_when_drop_group_has_left_out_item(): void {
        [, , $items] = $this->drop_category();
        $items['g1']->set_hidden(1);
        $summary = $this->summary_for($this->student);
        $this->assertFalse($summary->whatifavailable);
        $this->assertSame('whatifhiddenindrop', $summary->whatifreason);

        $summary = $this->summary_for($this->teacher);
        $this->assertTrue($summary->whatifavailable);
        $this->assertNull($summary->whatifreason);
    }

    /**
     * The weight total counts a drop group once, at its group weight.
     */
    public function test_weight_total_counts_drop_group_once(): void {
        [$catid] = $this->drop_category();
        $summary = $this->summary_for($this->teacher);
        $this->assertEqualsWithDelta(30.0, $summary->groups[$catid]->percent, 0.001);
        $this->assertEqualsWithDelta(100.0, $summary->weighttotal, 0.001);
        $this->assertFalse($summary->hasunknownweights);
    }

    /**
     * Extra credit is left out of the weight total.
     */
    public function test_weight_total_leaves_out_extra_credit(): void {
        $this->manual_item('Bonus', ['grademax' => 10, 'aggregationcoef' => 1]);
        $summary = $this->summary_for($this->teacher);
        $byname = array_column($summary->rows, null, 'name');
        $this->assertTrue($byname['Bonus']->extracredit);
        // Natural weights are stored to five decimals: 3 x 33.333 = 99.999.
        $this->assertEqualsWithDelta(100.0, $summary->weighttotal, 0.01);
    }

    /**
     * Only the logged in user's summary can be built.
     */
    public function test_build_refuses_another_user(): void {
        $this->setUser($this->teacher);
        $course = get_course($this->course->id);
        $builder = new row_builder($course, (int) $this->student->id, []);
        $this->expectException(\coding_exception::class);
        $builder->build(new weight_calculator((int) $course->id), new date_resolver($course, (int) $this->teacher->id));
    }

    /**
     * Stale Natural weights are reported so the teacher warning can say so.
     */
    public function test_weights_stale_until_regraded(): void {
        $summary = $this->summary_for($this->teacher);
        $this->assertFalse($summary->weightsstale);
        $this->manual_item('Late addition');
        $summary = $this->summary_without_regrade($this->teacher);
        $this->assertTrue($summary->weightsstale);
        $this->assertTrue($summary->hasunknownweights);
    }

    /**
     * A student's export has no trace of a hidden item.
     */
    public function test_export_payload_has_no_hidden_rows(): void {
        $this->scope_weights();
        $this->examitem->set_hidden(1);
        $export = $this->export_for($this->student);
        $this->assertNotSame('', $export['whatifjson']);
        $payload = json_decode($export['whatifjson'], true);
        $ids = array_column($payload['rows'], 'id');
        $this->assertEqualsCanonicalizing([(int) $this->quizitem->id, (int) $this->projectitem->id], $ids);
        $this->assertNotContains((int) $this->examitem->id, $ids);
        $this->assertStringNotContainsString('Final exam', json_encode($export));
        $this->assertSame([], $payload['groups']);
        $this->assertStringContainsString('"groups":{}', $export['whatifjson']);

        // The teacher sees it, flagged.
        $export = $this->export_for($this->teacher, true);
        $this->assertStringContainsString('Final exam', json_encode($export));
    }

    /**
     * The rendered table for a student has no trace of a hidden item; the teacher's flags it.
     */
    public function test_rendered_html_has_no_hidden_row(): void {
        global $PAGE;
        $this->scope_weights();
        $this->examitem->set_hidden(1);
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('block_assessmentsummary/summary', $this->export_for($this->student));
        $this->assertStringContainsString('Quiz 1', $html);
        $this->assertStringNotContainsString('Final exam', $html);
        $html = $output->render_from_template('block_assessmentsummary/summary', $this->export_for($this->teacher, true));
        $this->assertStringContainsString('Final exam', $html);
        $this->assertStringContainsString(get_string('hiddenfromstudents', 'block_assessmentsummary'), $html);
    }

    /**
     * A drop group's label and items have their own table body; rows outside the group are not in it.
     */
    public function test_rendered_drop_group_has_own_tbody(): void {
        global $PAGE;
        [, , $items] = $this->drop_category();
        // The group sits between ungrouped rows: Quiz 1, the group, Project report, Final exam.
        $this->set_sortorder([$this->quizitem, $items['g1'], $items['g2'], $items['g3'], $this->projectitem,
            $this->examitem]);
        $html = $PAGE->get_renderer('core')->render_from_template(
            'block_assessmentsummary/summary',
            $this->export_for($this->student)
        );
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $label = $xpath->query('//th[@scope="rowgroup"]');
        $this->assertSame(1, $label->length);
        $tbody = $label->item(0)->parentNode->parentNode;
        $this->assertSame('tbody', $tbody->nodeName);
        $names = [];
        foreach ($xpath->query('.//th[@scope="row"]', $tbody) as $th) {
            $names[] = trim($th->textContent);
        }
        sort($names);
        $this->assertSame(['Test 1', 'Test 2', 'Test 3'], $names);
        // Every assessment row is still rendered, in some tbody.
        $this->assertSame(6, $xpath->query('//tbody/tr/th[@scope="row"]')->length);
        $this->assertSame(3, $xpath->query('//tbody')->length);
    }

    /**
     * The payload carries drop groups and what the What-If needs per row.
     */
    public function test_export_payload_shape(): void {
        [$catid, , $items] = $this->drop_category();
        $export = $this->export_for($this->student);
        $payload = json_decode($export['whatifjson'], true);
        $this->assertSame(['rows', 'groups'], array_keys($payload));
        $this->assertSame(['id', 'weight', 'extracredit', 'group'], array_keys($payload['rows'][0]));
        $byid = array_column($payload['rows'], null, 'id');
        $this->assertSame($catid, $byid[$items['g1']->id]['group']);
        $this->assertNull($byid[$this->quizitem->id]['group']);
        $this->assertEqualsWithDelta(10.0, $byid[$this->quizitem->id]['weight'], 0.001);
        $this->assertFalse($byid[$this->quizitem->id]['extracredit']);
        $this->assertSame(['weight', 'droplow', 'itemcount'], array_keys($payload['groups'][$catid]));
        $this->assertEqualsWithDelta(30.0, $payload['groups'][$catid]['weight'], 0.001);
        $this->assertSame(1, $payload['groups'][$catid]['droplow']);
        $this->assertSame(3, $payload['groups'][$catid]['itemcount']);

        // A label row precedes the group's items, with no box.
        $labels = array_values(array_filter($this->flat_rows($export), fn($r) => $r['islabel']));
        $this->assertCount(1, $labels);
        $this->assertSame('Weekly tests', $labels[0]['name']);
        $this->assertSame('30', $labels[0]['weight']);
        $this->assertSame('Lowest 1 dropped', $labels[0]['droplowest']);
        $this->assertFalse($labels[0]['hasbox']);
    }

    /**
     * A teacher is told why students may not get the What-If when a drop group holds an item hidden from them.
     */
    public function test_teacher_told_when_drop_group_has_hidden_item(): void {
        [, , $items] = $this->drop_category();
        $line = get_string('whatifhiddenindrop', 'block_assessmentsummary');

        // Nothing hidden: no line.
        $export = $this->export_for($this->teacher, true);
        $this->assertNull($export['whatifreason']);

        $items['g1']->set_hidden(1);
        $export = $this->export_for($this->teacher, true);
        $this->assertTrue($export['showwhatif']);
        $this->assertNotSame('', $export['whatifjson']);
        $this->assertSame($line, $export['whatifreason']);

        // The student never sees the line, and gets no calculator.
        $export = $this->export_for($this->student);
        $this->assertNull($export['whatifreason']);
        $this->assertFalse($export['showwhatif']);

        // Not when the What-If is switched off.
        $export = $this->export($this->summary_for($this->teacher), true, ['showwhatif' => 0]);
        $this->assertNull($export['whatifreason']);

        // A hidden item outside any drop group does not trigger it.
        $items['g1']->set_hidden(0);
        $this->examitem->set_hidden(1);
        $this->assertNull($this->export_for($this->teacher, true)['whatifreason']);
    }

    /**
     * No teacher line when students have no row in the drop group at all, so they keep the calculator.
     */
    public function test_no_teacher_line_when_whole_drop_group_hidden(): void {
        [$catid, , $items] = $this->drop_category();
        // Every item hidden.
        foreach ($items as $item) {
            $item->set_hidden(1);
        }
        $this->assertNull($this->export_for($this->teacher, true)['whatifreason']);
        $export = $this->export_for($this->student);
        $this->assertTrue($export['showwhatif']);

        // The category itself hidden (cascades to its items).
        foreach ($items as $item) {
            $item->set_hidden(0);
        }
        $category = \grade_category::fetch(['id' => $catid]);
        $category->load_grade_item()->set_hidden(1, true);
        $this->assertNull($this->export_for($this->teacher, true)['whatifreason']);
        $this->assertTrue($this->export_for($this->student)['showwhatif']);
    }

    /**
     * An item name with "&" gives a box label that is escaped once.
     */
    public function test_box_label_escaped_once(): void {
        global $PAGE;
        $this->scope_weights();
        $this->manual_item('Q&A quiz');
        $html = $PAGE->get_renderer('core')->render_from_template(
            'block_assessmentsummary/summary',
            $this->export_for($this->student)
        );
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $labels = [];
        foreach ((new \DOMXPath($doc))->query('//label') as $label) {
            $labels[] = trim($label->textContent);
        }
        $this->assertContains('Mark for Q&A quiz, as a percentage', $labels);
    }

    /**
     * The payload is always a string, and the template puts it in data-whatif for the script.
     */
    public function test_rendered_whatif_markup(): void {
        global $PAGE;
        $this->scope_weights();
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('block_assessmentsummary/summary', $this->export_for($this->student));
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $root = $xpath->query('//*[@data-whatif]');
        $this->assertSame(1, $root->length);
        $payload = json_decode($root->item(0)->getAttribute('data-whatif'), true);
        $this->assertCount(3, $payload['rows']);
        // One labelled box per row, a status region and the note.
        $boxes = $xpath->query('//input[@type="text"][@inputmode="decimal"]');
        $this->assertSame(3, $boxes->length);
        $this->assertSame(1, $xpath->query('//*[@role="status"][@aria-live="polite"]')->length);
        $this->assertStringContainsString(get_string('whatifnote', 'block_assessmentsummary'), $html);
        $this->assertStringContainsString(
            get_string('whatiflabel', 'block_assessmentsummary', 'Quiz 1'),
            $html
        );

        // Scale items and drop group label rows get no box.
        $scale = $this->getDataGenerator()->create_scale();
        $this->manual_item('Participation', ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => $scale->id]);
        [, , $items] = $this->drop_category();
        $html = $output->render_from_template('block_assessmentsummary/summary', $this->export_for($this->student));
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $this->assertStringNotContainsString('Participation, as a percentage', $html);
        $this->assertSame(6, $xpath->query('//input[@type="text"]')->length);
        $this->assertSame(0, $xpath->query('//th[@scope="rowgroup"]//input')->length);

        // No calculator, no markup.
        $html = $output->render_from_template(
            'block_assessmentsummary/summary',
            $this->export($this->summary_for($this->student), false, ['showwhatif' => 0])
        );
        $this->assertStringNotContainsString('data-whatif', $html);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString(get_string('whatifnote', 'block_assessmentsummary'), $html);
    }

    /**
     * No What-If at all when no row has a box to type in.
     */
    public function test_no_whatif_when_no_row_has_a_box(): void {
        global $PAGE;
        $this->scope_weights();
        $scale = $this->getDataGenerator()->create_scale();
        foreach ([$this->quizitem, $this->projectitem, $this->examitem] as $item) {
            $item->gradetype = GRADE_TYPE_SCALE;
            $item->scaleid = $scale->id;
            $item->update();
        }
        $export = $this->export_for($this->student);
        $this->assertFalse($export['showwhatif']);
        $this->assertSame('', $export['whatifjson']);
        $html = $PAGE->get_renderer('core')->render_from_template('block_assessmentsummary/summary', $export);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString(get_string('whatifnote', 'block_assessmentsummary'), $html);
    }

    /**
     * No payload when the What-If is not shown; the reason goes to teachers only.
     */
    public function test_export_without_whatif(): void {
        $category = \grade_category::fetch_course_category($this->course->id);
        $category->aggregation = GRADE_AGGREGATE_MEAN;
        $category->update();
        $export = $this->export_for($this->student);
        $this->assertSame('', $export['whatifjson']);
        $this->assertFalse($export['showwhatif']);
        $this->assertNull($export['whatifreason']);
        $this->assertNull($export['warning']);
        $export = $this->export_for($this->teacher, true);
        $this->assertSame(get_string('whatifunsupported', 'block_assessmentsummary'), $export['whatifreason']);
        $this->assertSame(get_string('warningunknown', 'block_assessmentsummary'), $export['warning']);

        // Weights or What-If switched off: no payload.
        $this->scope_weights();
        foreach ([['showweights' => 0, 'showwhatif' => 1], ['showweights' => 1, 'showwhatif' => 0]] as $settings) {
            $export = $this->export($this->summary_for($this->student), false, $settings);
            $this->assertSame('', $export['whatifjson']);
            $this->assertFalse($export['showwhatif']);
            $this->assertSame((bool) $settings['showweights'], $export['showweights']);
        }
    }

    /**
     * The teacher warning: stale first, then unknown, then a total that is not 100.
     */
    public function test_export_teacher_warning(): void {
        $this->scope_weights();
        $this->assertNull($this->export_for($this->teacher, true)['warning']);

        // Final exam left out: 10 + 40.
        $summary = $this->summary_without_regrade($this->teacher, [$this->examitem->id]);
        $this->assertSame(
            get_string('warningtotal', 'block_assessmentsummary', '50'),
            $this->export($summary, true)['warning']
        );
        // Not for students, nor when weights are not shown.
        $this->assertNull($this->export($summary, false)['warning']);
        $this->assertNull($this->export($summary, true, ['showweights' => 0])['warning']);

        // Unsupported method.
        $category = \grade_category::fetch_course_category($this->course->id);
        $category->aggregation = GRADE_AGGREGATE_MEAN;
        $category->update();
        $this->assertSame(
            get_string('warningunknown', 'block_assessmentsummary'),
            $this->export($this->summary_for($this->teacher), true)['warning']
        );

        // Natural, not yet regraded: the stale wording, checked before the others.
        $category->aggregation = GRADE_AGGREGATE_SUM;
        $category->update();
        $summary = $this->summary_without_regrade($this->teacher);
        $this->assertTrue($summary->weightsstale);
        $this->assertSame(get_string('warningstale', 'block_assessmentsummary'), $this->export($summary, true)['warning']);
    }

    /**
     * Rows carry the flags the template needs.
     */
    public function test_export_row_flags(): void {
        $this->scope_weights();
        $this->set_dates(true);
        $this->set_due($this->quiz, self::BASE);
        $scale = $this->getDataGenerator()->create_scale();
        $this->manual_item('Participation', ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => $scale->id]);
        $this->examitem->set_hidden(1);
        $export = $this->export_for($this->teacher, true);
        $this->assertTrue($export['datesenabled']);
        $byname = array_column($this->flat_rows($export), null, 'name');
        $this->assertFalse($byname['Participation']['hasbox']);
        $this->assertTrue($byname['Quiz 1']['hasbox']);
        $this->assertTrue($byname['Final exam']['hiddenfromstudents']);
        $this->assertFalse($byname['Quiz 1']['hiddenfromstudents']);
        $this->assertSame('10', $byname['Quiz 1']['weight']);
        $this->assertTrue($byname['Quiz 1']['hasweight']);
        $this->assertSame(userdate(self::BASE, "%a %d\u{00A0}%b"), $byname['Quiz 1']['due']);
        $this->assertSame(
            userdate(self::BASE, get_string('strftimedaydatetime', 'langconfig')),
            $byname['Quiz 1']['duefull']
        );
        $this->assertSame('', $byname['Final exam']['duefull']);
        $this->assertSame(get_string('nodate', 'block_assessmentsummary'), $byname['Final exam']['due']);
        $this->assertNotEmpty($byname['Quiz 1']['url']);
        $this->assertNull($byname['Final exam']['url']);
    }

    /**
     * Names are formatted: markup stripped, multilang resolved.
     */
    public function test_export_formats_names(): void {
        $this->scope_weights();
        $this->manual_item('<script>x</script>Quiz');
        $this->manual_item('<span lang="en" class="multilang">Essay</span><span lang="fr" class="multilang">Dissertation</span>');
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        set_config('filterall', 1);
        $export = $this->export_for($this->student);
        $names = array_column($this->flat_rows($export), 'name');
        foreach ($names as $name) {
            $this->assertStringNotContainsString('<script', $name);
        }
        $this->assertContains('Essay', $names);
        $this->assertStringNotContainsString('Dissertation', json_encode($export));
    }

    /**
     * One decimal place, trailing .0 dropped.
     */
    public function test_number_format(): void {
        $format = [\block_assessmentsummary\output\summary_block::class, 'format_number'];
        $this->assertSame('10', $format(10.0));
        $this->assertSame('12.5', $format(12.5));
        $this->assertSame('12.3', $format(12.25));
        $this->assertSame('0', $format(0.0));
        $this->assertSame('100', $format(100.0));
        $this->assertSame('33.3', $format(100 / 3));
    }
}
