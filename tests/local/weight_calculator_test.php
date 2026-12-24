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
 * Tests for weights.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * Tests for the weight calculator.
 *
 * Expected values are worked by hand from the Gradebook setup page values.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_assessmentsummary\local\weight_calculator
 * @covers     \block_assessmentsummary\local\weight_result
 * @covers     \block_assessmentsummary\local\drop_group
 */
final class weight_calculator_test extends \advanced_testcase {
    /** @var int Course id. */
    private $courseid;

    /**
     * Create an empty course.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->courseid = (int) $this->getDataGenerator()->create_course()->id;
    }

    /**
     * Set the course category's aggregation.
     *
     * @param int $aggregation Aggregation constant.
     * @return \grade_category
     */
    private function course_category(int $aggregation): \grade_category {
        $category = \grade_category::fetch_course_category($this->courseid);
        $category->aggregation = $aggregation;
        $category->update();
        return $category;
    }

    /**
     * Create a grade category.
     *
     * @param int $parent Parent category id.
     * @param int $aggregation Aggregation constant.
     * @param array $extra Extra category properties.
     * @param float|null $coef Weighted mean coefficient of the category in its parent.
     * @return \grade_category
     */
    private function category(int $parent, int $aggregation, array $extra = [], ?float $coef = null): \grade_category {
        $record = $this->getDataGenerator()->create_grade_category(array_merge([
            'courseid' => $this->courseid,
            'parent' => $parent,
            'aggregation' => $aggregation,
        ], $extra));
        $category = \grade_category::fetch(['id' => $record->id]);
        if ($coef !== null) {
            $item = $category->load_grade_item();
            $item->aggregationcoef = $coef;
            $item->update();
        }
        return $category;
    }

    /**
     * Create a manual grade item.
     *
     * @param int $categoryid Category id.
     * @param float $grademax Maximum grade.
     * @param float $coef Aggregation coefficient (weight in Weighted mean, extra credit flag in Natural).
     * @param array $extra Extra item properties.
     * @return int Item id.
     */
    private function item(int $categoryid, float $grademax, float $coef = 0, array $extra = []): int {
        $record = $this->getDataGenerator()->create_grade_item(array_merge([
            'courseid' => $this->courseid,
            'categoryid' => $categoryid,
            'grademax' => $grademax,
            'aggregationcoef' => $coef,
        ], $extra));
        return (int) $record->id;
    }

    /**
     * Regrade the course and return a calculator.
     *
     * @return weight_calculator
     */
    private function calculator(): weight_calculator {
        grade_regrade_final_grades($this->courseid);
        return new weight_calculator($this->courseid);
    }

    /**
     * Weight of an item.
     *
     * @param weight_calculator $calc Calculator.
     * @param int $itemid Item id.
     * @return weight_result
     */
    private function weight_of(weight_calculator $calc, int $itemid): weight_result {
        return $calc->for_item(\grade_item::fetch(['id' => $itemid]));
    }

    /**
     * Natural: weight is the share of maximum grades.
     */
    public function test_natural_flat(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $a = $this->item($course->id, 10);
        $b = $this->item($course->id, 40);
        $c = $this->item($course->id, 50);
        $calc = $this->calculator();
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(40.0, $this->weight_of($calc, $b)->percent, 0.001);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $c)->percent, 0.001);
        $this->assertFalse($this->weight_of($calc, $a)->extracredit);
        $this->assertNull($this->weight_of($calc, $a)->dropgroupid);
    }

    /**
     * Weighted mean: weight is the coefficient over the sum of coefficients.
     */
    public function test_weighted_mean_flat(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $a = $this->item($course->id, 100, 1);
        $b = $this->item($course->id, 100, 4);
        $c = $this->item($course->id, 100, 5);
        $calc = $this->calculator();
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(40.0, $this->weight_of($calc, $b)->percent, 0.001);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $c)->percent, 0.001);
    }

    /**
     * Shares multiply up the categories.
     */
    public function test_nested_categories_multiply(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $a = $this->category($course->id, GRADE_AGGREGATE_SUM, [], 3);
        $x = $this->item($course->id, 100, 7);
        $a1 = $this->item($a->id, 20);
        $a2 = $this->item($a->id, 60);
        $calc = $this->calculator();
        $this->assertEqualsWithDelta(7.5, $this->weight_of($calc, $a1)->percent, 0.001);
        $this->assertEqualsWithDelta(22.5, $this->weight_of($calc, $a2)->percent, 0.001);
        $this->assertEqualsWithDelta(70.0, $this->weight_of($calc, $x)->percent, 0.001);
    }

    /**
     * A category using another aggregation leaves its items blank.
     */
    public function test_unsupported_aggregation_blank(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $a = $this->category($course->id, GRADE_AGGREGATE_MEAN);
        $a1 = $this->item($a->id, 10);
        $a2 = $this->item($a->id, 30);
        $x = $this->item($course->id, 100);
        $calc = $this->calculator();
        $this->assertNull($this->weight_of($calc, $a1)->percent);
        $this->assertNull($this->weight_of($calc, $a2)->percent);
        // A's total keeps its default maximum of 100, so X is half the course.
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $x)->percent, 0.001);
    }

    /**
     * An unsupported course category leaves everything blank.
     */
    public function test_unsupported_ancestor_blank(): void {
        $course = $this->course_category(GRADE_AGGREGATE_MEDIAN);
        $a = $this->category($course->id, GRADE_AGGREGATE_SUM);
        $a1 = $this->item($a->id, 10);
        $x = $this->item($course->id, 100);
        $calc = $this->calculator();
        $this->assertNull($this->weight_of($calc, $a1)->percent);
        $this->assertNull($this->weight_of($calc, $x)->percent);
    }

    /**
     * Natural extra credit is flagged and keeps its share.
     */
    public function test_extra_credit_natural(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $a = $this->item($course->id, 50);
        $b = $this->item($course->id, 50);
        $ec = $this->item($course->id, 10, 1);
        $calc = $this->calculator();
        $this->assertTrue($this->weight_of($calc, $ec)->extracredit);
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $ec)->percent, 0.001);
        $this->assertFalse($this->weight_of($calc, $a)->extracredit);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $b)->percent, 0.001);
    }

    /**
     * Items inside an extra credit category are extra credit too.
     */
    public function test_extra_credit_category_marks_its_items(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $this->item($course->id, 50);
        $this->item($course->id, 50);
        $bonus = $this->category($course->id, GRADE_AGGREGATE_SUM);
        $total = $bonus->load_grade_item();
        $total->aggregationcoef = 1;
        $total->update();
        $item = $this->item($bonus->id, 10);
        $calc = $this->calculator();
        $this->assertTrue($this->weight_of($calc, $item)->extracredit);
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $item)->percent, 0.001);
    }

    /**
     * A calculated course total ignores the aggregation, so every weight is blank.
     */
    public function test_calculated_course_total_blank(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $a = $this->category($course->id, GRADE_AGGREGATE_SUM);
        $a1 = $this->item($a->id, 10);
        $x = $this->item($course->id, 40);
        $total = $course->load_grade_item();
        $total->calculation = '=##gi' . $x . '##*0.7+##gi' . $a1 . '##*0.3';
        $total->update();
        $calc = $this->calculator();
        $this->assertNull($this->weight_of($calc, $a1)->percent);
        $this->assertNull($this->weight_of($calc, $x)->percent);
    }

    /**
     * A calculated category total blanks only that category's items.
     */
    public function test_calculated_category_total_blank(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $a = $this->category($course->id, GRADE_AGGREGATE_WEIGHTED_MEAN, [], 1);
        $a1 = $this->item($a->id, 100, 1);
        $a2 = $this->item($a->id, 100, 3);
        $x = $this->item($course->id, 100, 1);
        $total = $a->load_grade_item();
        $total->calculation = '=##gi' . $a1 . '##';
        $total->update();
        $calc = $this->calculator();
        $this->assertNull($this->weight_of($calc, $a1)->percent);
        $this->assertNull($this->weight_of($calc, $a2)->percent);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $x)->percent, 0.001);
    }

    /**
     * A drop-lowest category inside an extra credit category is unsupported.
     */
    public function test_drop_lowest_inside_extra_credit_unsupported(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $this->item($course->id, 50);
        $this->item($course->id, 50);
        $bonus = $this->category($course->id, GRADE_AGGREGATE_SUM);
        $bonustotal = $bonus->load_grade_item();
        $bonustotal->aggregationcoef = 1;
        $bonustotal->update();
        $d = $this->category($bonus->id, GRADE_AGGREGATE_SUM, ['droplow' => 1]);
        $items = [$this->item($d->id, 10), $this->item($d->id, 10), $this->item($d->id, 10)];
        $calc = $this->calculator();
        $this->assertTrue($calc->for_item($d->load_grade_item())->extracredit);
        $this->assertNull($calc->drop_group($d->id));
        foreach ($items as $itemid) {
            $this->assertNull($this->weight_of($calc, $itemid)->percent);
        }
    }

    /**
     * A zero coefficient is a zero weight.
     */
    public function test_zero_weight(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $a = $this->item($course->id, 100, 0);
        $b = $this->item($course->id, 100, 1);
        $calc = $this->calculator();
        $this->assertSame(0.0, $this->weight_of($calc, $a)->percent);
        $this->assertEqualsWithDelta(100.0, $this->weight_of($calc, $b)->percent, 0.001);
    }

    /**
     * An applied drop-lowest category forms a group.
     */
    public function test_drop_lowest_applied(): void {
        // The brief's course was unspecified; it is Weighted mean (D 3, X 7) so that D is exactly 30%.
        // In a Natural course D would not be 30 of 100: see test_drop_lowest_reduces_natural_maximum.
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $d = $this->category($course->id, GRADE_AGGREGATE_SUM, ['droplow' => 1, 'fullname' => 'Quizzes'], 3);
        $items = [$this->item($d->id, 10), $this->item($d->id, 10), $this->item($d->id, 10)];
        $this->item($course->id, 100, 7);
        $calc = $this->calculator();
        foreach ($items as $itemid) {
            $result = $this->weight_of($calc, $itemid);
            $this->assertSame((int) $d->id, $result->dropgroupid);
            $this->assertEqualsWithDelta(10.0, $result->percent, 0.001);
        }
        $group = $calc->drop_group($d->id);
        $this->assertNotNull($group);
        $this->assertSame((int) $d->id, $group->categoryid);
        $this->assertSame('Quizzes', $group->name);
        $this->assertEqualsWithDelta(30.0, $group->percent, 0.001);
        $this->assertSame(1, $group->droplow);
        $this->assertSame(3, $group->itemcount);
    }

    /**
     * In Natural, Moodle takes the dropped items out of the category's maximum grade.
     *
     * grade_category::auto_update_max() applies the limit rules to the maximum grades, so D
     * (three items out of 10, lowest dropped) is out of 20, and the setup page shows D at 20%.
     */
    public function test_drop_lowest_reduces_natural_maximum(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $d = $this->category($course->id, GRADE_AGGREGATE_SUM, ['droplow' => 1]);
        $items = [$this->item($d->id, 10), $this->item($d->id, 10), $this->item($d->id, 10)];
        $x = $this->item($course->id, 80);
        $calc = $this->calculator();
        $this->assertEqualsWithDelta(20.0, (float) $d->load_grade_item()->grademax, 0.001);
        $this->assertEqualsWithDelta(20.0, $calc->drop_group($d->id)->percent, 0.001);
        $this->assertEqualsWithDelta(80.0, $this->weight_of($calc, $x)->percent, 0.001);
        // Each item is a third of D (Moodle stores 0.33333).
        $this->assertEqualsWithDelta(20.0 / 3, $this->weight_of($calc, $items[0])->percent, 0.001);
    }

    /**
     * Drop lowest that Moodle does not apply is ignored.
     */
    public function test_drop_lowest_not_applied_is_ignored(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $d = $this->category($course->id, GRADE_AGGREGATE_SUM, ['droplow' => 1]);
        $d1 = $this->item($d->id, 10);
        $d2 = $this->item($d->id, 10);
        $d3 = $this->item($d->id, 20);
        $x = $this->item($course->id, 60);
        $calc = $this->calculator();
        $this->assertNull($this->weight_of($calc, $d1)->dropgroupid);
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $d1)->percent, 0.001);
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $d2)->percent, 0.001);
        $this->assertEqualsWithDelta(20.0, $this->weight_of($calc, $d3)->percent, 0.001);
        $this->assertEqualsWithDelta(60.0, $this->weight_of($calc, $x)->percent, 0.001);
        $this->assertNull($calc->drop_group($d->id));
    }

    /**
     * Weighted mean drop lowest with unequal coefficients is unsupported.
     */
    public function test_weighted_mean_drop_lowest_unequal_unsupported(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $d = $this->category($course->id, GRADE_AGGREGATE_WEIGHTED_MEAN, ['droplow' => 1], 1);
        $items = [$this->item($d->id, 100, 1), $this->item($d->id, 100, 1), $this->item($d->id, 100, 2)];
        $x = $this->item($course->id, 100, 1);
        $calc = $this->calculator();
        foreach ($items as $itemid) {
            $this->assertNull($this->weight_of($calc, $itemid)->percent);
        }
        $this->assertNull($calc->drop_group($d->id));
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $x)->percent, 0.001);
    }

    /**
     * Weighted mean drop lowest with equal coefficients is a group.
     */
    public function test_weighted_mean_drop_lowest_equal_is_group(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $d = $this->category($course->id, GRADE_AGGREGATE_WEIGHTED_MEAN, ['droplow' => 1], 1);
        $items = [$this->item($d->id, 100, 2), $this->item($d->id, 50, 2), $this->item($d->id, 100, 2),
            $this->item($d->id, 100, 2)];
        $this->item($course->id, 100, 3);
        $calc = $this->calculator();
        foreach ($items as $itemid) {
            $this->assertSame((int) $d->id, $this->weight_of($calc, $itemid)->dropgroupid);
            $this->assertEqualsWithDelta(6.25, $this->weight_of($calc, $itemid)->percent, 0.001);
        }
        $group = $calc->drop_group($d->id);
        $this->assertEqualsWithDelta(25.0, $group->percent, 0.001);
        $this->assertSame(4, $group->itemcount);
    }

    /**
     * Applied keep highest is unsupported.
     */
    public function test_keep_highest_unsupported(): void {
        // Moodle's default site settings force "Keep highest" to none; unforce it so a category can use it.
        set_config('grade_keephigh_flag', 0);
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $k = $this->category($course->id, GRADE_AGGREGATE_SUM, ['keephigh' => 2]);
        $items = [$this->item($k->id, 10), $this->item($k->id, 10), $this->item($k->id, 10)];
        // Keeping the highest 2 makes K out of 20 (grade_category::auto_update_max()), so X is 80 of 100.
        $x = $this->item($course->id, 80);
        $calc = $this->calculator();
        foreach ($items as $itemid) {
            $this->assertNull($this->weight_of($calc, $itemid)->percent);
            $this->assertNull($this->weight_of($calc, $itemid)->dropgroupid);
        }
        $this->assertNull($calc->drop_group($k->id));
        $this->assertEqualsWithDelta(80.0, $this->weight_of($calc, $x)->percent, 0.001);
    }

    /**
     * A site-forced category setting that differs from the category's own is blank.
     *
     * Moodle aggregates with the forced value but works out Natural maximum grades with the stored one.
     */
    public function test_forced_setting_differing_from_stored_blank(): void {
        set_config('grade_keephigh_flag', 0);
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $k = $this->category($course->id, GRADE_AGGREGATE_SUM, ['keephigh' => 2]);
        $item = $this->item($k->id, 10);
        $this->item($k->id, 10);
        $x = $this->item($course->id, 70);
        set_config('grade_keephigh_flag', 1);
        $calc = $this->calculator();
        $this->assertSame(2, (int) \grade_category::fetch(['id' => $k->id])->keephigh);
        $this->assertNull($this->weight_of($calc, $item)->percent);
        $this->assertNotNull($this->weight_of($calc, $x)->percent);
    }

    /**
     * Weighted mean leaves items Moodle does not aggregate out of the sum of coefficients.
     */
    public function test_weighted_mean_ignores_items_not_aggregated(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        $a = $this->item($course->id, 100, 1);
        $b = $this->item($course->id, 100, 1);
        $this->item($course->id, 100, 5, ['gradetype' => GRADE_TYPE_TEXT]);
        $calc = $this->calculator();
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(50.0, $this->weight_of($calc, $b)->percent, 0.001);
    }

    /**
     * Natural weights are only brought up to date by a regrade, so until then they are blank.
     */
    public function test_natural_weights_blank_until_regraded(): void {
        $course = $this->course_category(GRADE_AGGREGATE_SUM);
        $a = $this->item($course->id, 10);
        $b = $this->item($course->id, 30);
        grade_regrade_final_grades($this->courseid);
        $c = $this->item($course->id, 60);

        // Moodle has not yet recalculated the shares: they still say 25% and 75% of 40.
        $stale = \grade_item::fetch(['id' => $a]);
        $this->assertEqualsWithDelta(0.25, $stale->aggregationcoef2, 0.0001);

        $calc = new weight_calculator($this->courseid);
        $this->assertNull($this->weight_of($calc, $a)->percent);
        $this->assertNull($this->weight_of($calc, $c)->percent);

        $calc = $this->calculator();
        $this->assertEqualsWithDelta(10.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(30.0, $this->weight_of($calc, $b)->percent, 0.001);
        $this->assertEqualsWithDelta(60.0, $this->weight_of($calc, $c)->percent, 0.001);
    }

    /**
     * Weighted mean needs no regrade: coefficients are what the teacher typed.
     */
    public function test_weighted_mean_not_blanked_before_regrade(): void {
        $course = $this->course_category(GRADE_AGGREGATE_WEIGHTED_MEAN);
        grade_regrade_final_grades($this->courseid);
        $a = $this->item($course->id, 100, 1);
        $b = $this->item($course->id, 100, 3);
        $calc = new weight_calculator($this->courseid);
        $this->assertEqualsWithDelta(25.0, $this->weight_of($calc, $a)->percent, 0.001);
        $this->assertEqualsWithDelta(75.0, $this->weight_of($calc, $b)->percent, 0.001);
    }
}
