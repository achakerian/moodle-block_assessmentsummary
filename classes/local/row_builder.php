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
 * Selects the assessment rows a user may see.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

use grade_category;
use grade_item;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Builds the list of rows for one user in one course.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class row_builder {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var int User id. */
    private int $userid;
    /** @var int[] Grade item ids excluded by the teacher. */
    private array $excludeditemids;
    /** @var array|null Cached classification: item id => [row|null, item]. */
    private ?array $classified = null;
    /** @var grade_category[] Categories by id. */
    private array $categories = [];
    /** @var grade_item[] Category grade items by category id. */
    private array $categoryitems = [];

    /**
     * Constructor.
     *
     * @param \stdClass $course Course record.
     * @param int $userid User the rows are for.
     * @param int[] $excludeditemids Grade item ids to leave out.
     */
    public function __construct(\stdClass $course, int $userid, array $excludeditemids) {
        $this->course = $course;
        $this->userid = $userid;
        $this->excludeditemids = array_map('intval', $excludeditemids);
    }

    /**
     * Rows the user may see, in gradebook sort order, before weights and dates.
     *
     * @return row[]
     */
    public function select_rows(): array {
        $rows = [];
        foreach ($this->classify() as $entry) {
            if ($entry['row'] !== null) {
                $rows[] = $entry['row'];
            }
        }
        usort($rows, fn($a, $b) => $a->sortorder <=> $b->sortorder);
        return $rows;
    }

    /**
     * Whether any gradable item under a category (recursively) was left out for this user.
     *
     * @param int $categoryid Grade category id.
     * @return bool
     */
    public function has_left_out_items_in_category(int $categoryid): bool {
        foreach ($this->classify() as $entry) {
            if ($entry['row'] === null && $this->is_under($entry['item']->categoryid, $categoryid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a category is the given one or a descendant of it.
     *
     * @param int|null $categoryid Category to test.
     * @param int $ancestorid Candidate ancestor.
     * @return bool
     */
    private function is_under(?int $categoryid, int $ancestorid): bool {
        $seen = [];
        while ($categoryid && !isset($seen[$categoryid])) {
            if ($categoryid == $ancestorid) {
                return true;
            }
            $seen[$categoryid] = true;
            $categoryid = isset($this->categories[$categoryid]) ? (int) $this->categories[$categoryid]->parent : 0;
        }
        return false;
    }

    /**
     * Whether a category or any ancestor is hidden.
     *
     * @param int|null $categoryid Category id.
     * @return bool
     */
    private function category_hidden(?int $categoryid): bool {
        $seen = [];
        while ($categoryid && !isset($seen[$categoryid]) && isset($this->categories[$categoryid])) {
            $seen[$categoryid] = true;
            $category = $this->categories[$categoryid];
            if ($category->is_hidden()) {
                return true;
            }
            if (isset($this->categoryitems[$categoryid]) && $this->categoryitems[$categoryid]->is_hidden()) {
                return true;
            }
            $categoryid = (int) $category->parent;
        }
        return false;
    }

    /**
     * Classify every candidate item once.
     *
     * @return array Item id => ['item' => grade_item, 'row' => row|null].
     */
    private function classify(): array {
        if ($this->classified !== null) {
            return $this->classified;
        }
        $this->classified = [];

        $items = grade_item::fetch_all(['courseid' => $this->course->id]) ?: [];
        foreach (grade_category::fetch_all(['courseid' => $this->course->id]) ?: [] as $category) {
            $this->categories[(int) $category->id] = $category;
        }
        foreach ($items as $item) {
            if ($item->itemtype === 'category' && isset($this->categories[(int) $item->iteminstance])) {
                $this->categoryitems[(int) $item->iteminstance] = $item;
            }
        }

        $context = \context_course::instance($this->course->id);
        $canviewhidden = has_capability('moodle/grade:viewhidden', $context, $this->userid);
        $modinfo = get_fast_modinfo($this->course, $this->userid);

        foreach ($items as $item) {
            if (!in_array($item->itemtype, ['mod', 'manual'], true) || !empty($item->outcomeid)) {
                continue;
            }
            if (in_array((int) $item->gradetype, [GRADE_TYPE_NONE, GRADE_TYPE_TEXT], true)) {
                continue;
            }
            $this->classified[(int) $item->id] = [
                'item' => $item,
                'row' => $this->make_row($item, $canviewhidden, $modinfo),
            ];
        }
        return $this->classified;
    }

    /**
     * Build the row for an item, or null if it is left out for this user.
     *
     * @param grade_item $item Grade item.
     * @param bool $canviewhidden Whether the user can see hidden grade items.
     * @param \course_modinfo $modinfo Course info for the user.
     * @return row|null
     */
    private function make_row(grade_item $item, bool $canviewhidden, \course_modinfo $modinfo): ?row {
        if (in_array((int) $item->id, $this->excludeditemids, true)) {
            return null;
        }
        $hidden = $item->is_hidden() || $this->category_hidden($item->categoryid ? (int) $item->categoryid : null);
        if ($hidden && !$canviewhidden) {
            return null;
        }

        $cm = null;
        $url = null;
        if ($item->itemtype === 'mod') {
            $instances = $modinfo->get_instances_of($item->itemmodule);
            $cm = $instances[$item->iteminstance] ?? null;
            if ($cm === null || $cm->deletioninprogress) {
                return null;
            }
            if (!$canviewhidden && !$cm->is_visible_on_course_page()) {
                return null;
            }
            $url = $cm->uservisible ? $cm->url : null;
        }

        return new row(
            (int) $item->id,
            (string) $item->itemname,
            $url,
            $hidden,
            (int) $item->sortorder,
            $item->categoryid ? (int) $item->categoryid : null,
            (int) $item->itemnumber,
            $cm,
        );
    }
}
