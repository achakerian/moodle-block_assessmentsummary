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
 * Works out each grade item's share of the course total.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

use grade_category;
use grade_item;

/**
 * Works out each grade item's share of the course total from the gradebook setup, never from grades.
 *
 * Only Natural and Weighted mean of grades are supported. Whenever the share cannot be known for
 * certain the weight is null (shown blank). Nothing is written to the gradebook.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class weight_calculator {
    /** @var grade_category[] Categories by id, with forced site settings applied. */
    private array $categories = [];
    /** @var grade_item[] Grade items by id. */
    private array $items = [];
    /** @var grade_item[] Course and category total items by category id. */
    private array $categoryitems = [];
    /** @var grade_item[][] Direct children of each category (items and category total items) by category id. */
    private array $children = [];
    /** @var bool True if Moodle has not yet recalculated Natural weights after a gradebook change. */
    private bool $stale = false;
    /** @var bool[] Memo: whether each category's own settings are supported, by category id. */
    private array $supported = [];
    /** @var bool[] Categories whose stored settings differ from the site's forced ones, by category id. */
    private array $forceddiffers = [];

    /**
     * Load the course's gradebook setup.
     *
     * @param int $courseid Course id.
     */
    public function __construct(
        /** @var int Course id. */
        private readonly int $courseid,
    ) {
        foreach (grade_category::fetch_all(['courseid' => $courseid]) ?: [] as $category) {
            $category = clone $category;
            $stored = array_map(fn($property) => $category->$property, $category->forceable);
            // Moodle aggregates with the site's forced category settings; this changes only our copy.
            $category->apply_forced_settings();
            if ($stored != array_map(fn($property) => $category->$property, $category->forceable)) {
                // Moodle then aggregates with the forced values but sets Natural maximum grades with the stored ones.
                $this->forceddiffers[(int) $category->id] = true;
            }
            $this->categories[(int) $category->id] = $category;
            $this->children[(int) $category->id] = [];
        }
        $this->items = grade_item::fetch_all(['courseid' => $courseid]) ?: [];
        foreach ($this->items as $item) {
            if ($item->itemtype === 'course' || $item->itemtype === 'category') {
                $this->categoryitems[(int) $item->iteminstance] = $item;
                if ($item->itemtype === 'course') {
                    // Natural weights are recalculated only by a regrade, which clears this flag.
                    $this->stale = !empty($item->needsupdate);
                }
            }
        }
        foreach ($this->items as $item) {
            $parentid = $this->parent_id($item);
            if ($parentid !== null && isset($this->children[$parentid])) {
                $this->children[$parentid][] = $item;
            }
        }
    }

    /**
     * Whether Moodle has yet to recalculate the course after a gradebook change (Natural weights blank until then).
     *
     * @return bool
     */
    public function needs_regrade(): bool {
        return $this->stale;
    }

    /**
     * The weight of a grade item.
     *
     * @param grade_item $item Grade item.
     * @return weight_result
     */
    public function for_item(grade_item $item): weight_result {
        $unknown = new weight_result(null);
        $node = $this->items[(int) $item->id] ?? null;
        if ($node === null) {
            return $unknown;
        }

        $share = 1.0;
        $extracredit = false;
        $dropgroupid = null;
        $first = true;
        $steps = 0;
        while (($parentid = $this->parent_id($node)) !== null) {
            $parent = $this->categories[$parentid] ?? null;
            if ($parent === null || !$this->category_supported($parent) || ++$steps > count($this->categories)) {
                // Unknown category, unsupported settings, or a broken (looping) category tree.
                return $unknown;
            }
            $counts = $this->counts($parent, $node);
            if ($first && $counts && $this->drop_applied($parent)) {
                $dropgroupid = $parentid;
            }
            $first = false;

            $nodeshare = $this->share_in_parent($parent, $node);
            if ($nodeshare === null) {
                return $unknown;
            }
            if ($counts && $this->is_extra_credit($parent, $node)) {
                // Anything inside an extra credit category is extra credit too.
                $extracredit = true;
            }
            $share *= $nodeshare;

            $node = $this->categoryitems[$parentid] ?? null;
            if ($node === null) {
                return $unknown;
            }
        }
        if ($node->itemtype !== 'course') {
            // The chain must end at the course total.
            return $unknown;
        }
        return new weight_result($share * 100.0, $extracredit, $dropgroupid);
    }

    /**
     * The drop-lowest group for a category, when Moodle applies the rule and the weights are known.
     *
     * @param int $categoryid Grade category id.
     * @return drop_group|null
     */
    public function drop_group(int $categoryid): ?drop_group {
        $category = $this->categories[$categoryid] ?? null;
        $total = $this->categoryitems[$categoryid] ?? null;
        if ($category === null || $total === null) {
            return null;
        }
        if (!$this->category_supported($category) || !$this->drop_applied($category)) {
            return null;
        }
        $weight = $this->for_item($total);
        if ($weight->percent === null) {
            return null;
        }
        $name = $category->fullname;
        if (empty($category->parent) && $name === '?') {
            $name = get_course($this->courseid)->fullname;
        }
        $itemcount = count($this->aggregated_children($category));
        return new drop_group($categoryid, $name, $weight->percent, (int) $category->droplow, $itemcount);
    }

    /**
     * The id of the category an item is aggregated in; for a category total, its category's parent.
     *
     * @param grade_item $item Grade item.
     * @return int|null Null for the course total.
     */
    private function parent_id(grade_item $item): ?int {
        if ($item->itemtype === 'course') {
            return null;
        }
        if ($item->itemtype === 'category') {
            $category = $this->categories[(int) $item->iteminstance] ?? null;
            return empty($category->parent) ? null : (int) $category->parent;
        }
        return empty($item->categoryid) ? null : (int) $item->categoryid;
    }

    /**
     * Whether Moodle aggregates an item in its parent category (as grade_item::depends_on() selects them).
     *
     * @param grade_category $parent Parent category.
     * @param grade_item $item Child item or category total.
     * @return bool
     */
    private function counts(grade_category $parent, grade_item $item): bool {
        global $CFG;
        $gradetype = (int) $item->gradetype;
        $scalecounts = $gradetype === GRADE_TYPE_SCALE && !empty($CFG->grade_includescalesinaggregation);
        if ($gradetype !== GRADE_TYPE_VALUE && !$scalecounts) {
            return false;
        }
        if (!empty($CFG->enableoutcomes) && empty($parent->aggregateoutcomes) && !empty($item->outcomeid)) {
            return false;
        }
        return true;
    }

    /**
     * The children Moodle aggregates in a category.
     *
     * @param grade_category $category Category.
     * @return grade_item[]
     */
    private function aggregated_children(grade_category $category): array {
        $children = $this->children[(int) $category->id] ?? [];
        return array_values(array_filter($children, fn(grade_item $child) => $this->counts($category, $child)));
    }

    /**
     * An item's share (0 to 1) of its parent category.
     *
     * @param grade_category $parent Parent category, Natural or Weighted mean.
     * @param grade_item $item Child item or category total.
     * @return float|null Null when not defined.
     */
    private function share_in_parent(grade_category $parent, grade_item $item): ?float {
        if (!$this->counts($parent, $item)) {
            // Moodle leaves it out of the aggregation altogether.
            return 0.0;
        }
        if ((int) $parent->aggregation === GRADE_AGGREGATE_SUM) {
            // Normalised by grade_category::auto_update_weights() at regrade; also set for extra credit.
            return max(0.0, (float) $item->aggregationcoef2);
        }
        // Weighted mean: coefficients of 0 or less add nothing (grade_category::aggregate_values_and_adjust_bounds()).
        $sum = 0.0;
        foreach ($this->aggregated_children($parent) as $child) {
            $sum += max(0.0, (float) $child->aggregationcoef);
        }
        if ($sum <= 0) {
            // Moodle gives the category no grade at all.
            return null;
        }
        return max(0.0, (float) $item->aggregationcoef) / $sum;
    }

    /**
     * Whether an item is extra credit in its parent (Natural only; Weighted mean has none).
     *
     * @param grade_category $parent Parent category.
     * @param grade_item $item Child item or category total.
     * @return bool
     */
    private function is_extra_credit(grade_category $parent, grade_item $item): bool {
        return (int) $parent->aggregation === GRADE_AGGREGATE_SUM && (float) $item->aggregationcoef > 0;
    }

    /**
     * Whether Moodle applies the category's drop-lowest rule.
     *
     * @param grade_category $category Category.
     * @return bool
     */
    private function drop_applied(grade_category $category): bool {
        return (int) $category->droplow > 0 && $category->can_apply_limit_rules();
    }

    /**
     * Whether the category's own settings let us know its children's shares.
     *
     * @param grade_category $category Category.
     * @return bool
     */
    private function category_supported(grade_category $category): bool {
        $id = (int) $category->id;
        if (!isset($this->supported[$id])) {
            $this->supported[$id] = $this->check_category($category);
        }
        return $this->supported[$id];
    }

    /**
     * Work out whether a category's own settings are supported.
     *
     * @param grade_category $category Category.
     * @return bool
     */
    private function check_category(grade_category $category): bool {
        if (!empty($this->forceddiffers[(int) $category->id])) {
            return false;
        }
        $total = $this->categoryitems[(int) $category->id] ?? null;
        if ($total === null || !empty($total->calculation)) {
            // A calculated total uses its formula, not the aggregation (grade_item::regrade_final_grades()).
            // Read the field: is_calculated() may write to the gradebook.
            return false;
        }
        $aggregation = (int) $category->aggregation;
        if ($aggregation !== GRADE_AGGREGATE_SUM && $aggregation !== GRADE_AGGREGATE_WEIGHTED_MEAN) {
            return false;
        }
        if ($aggregation === GRADE_AGGREGATE_SUM && $this->stale) {
            // Natural shares may be out of date until Moodle regrades the course.
            return false;
        }
        if ((int) $category->droplow > 0) {
            if (!$this->drop_applied($category)) {
                // Moodle ignores the rule, and so do we.
                return true;
            }
            return $this->drop_supported($category);
        }
        // Keep highest: grade_category::apply_limit_rules() only uses it when droplow is not set.
        return !((int) $category->keephigh > 0 && $category->can_apply_limit_rules());
    }

    /**
     * Whether an applied drop-lowest category can be shown as a group of equally weighted items.
     *
     * @param grade_category $category Category with an applied drop-lowest rule.
     * @return bool
     */
    private function drop_supported(grade_category $category): bool {
        $children = $this->aggregated_children($category);
        if ((int) $category->droplow >= count($children)) {
            // Every grade would be dropped.
            return false;
        }
        $total = $this->categoryitems[(int) $category->id] ?? null;
        if ($total === null || $this->for_item($total)->extracredit) {
            // The category is extra credit, itself or through an ancestor: the group would have to be shown as such.
            return false;
        }
        if ((int) $category->aggregation === GRADE_AGGREGATE_SUM) {
            // Moodle (grade_category::can_apply_limit_rules()) has already required equal weights and maximum
            // grades, no extra credit and no subcategories.
            return true;
        }
        // Weighted mean: Moodle allows any setup, so require what the What-If assumes.
        $first = (float) $children[0]->aggregationcoef;
        foreach ($children as $child) {
            if ($child->itemtype === 'category') {
                return false;
            }
            if (grade_floats_different($first, (float) $child->aggregationcoef)) {
                return false;
            }
        }
        return true;
    }
}
