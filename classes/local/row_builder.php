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
     * Everything the block shows: the rows with weights and dates, in display order, and the checks on them.
     *
     * Must be built for the logged in user (dates and course module visibility come from their own view).
     *
     * @param weight_calculator $weights Weights for this course.
     * @param date_resolver $dates Due dates for the logged in user in this course.
     * @return summary
     * @throws \coding_exception If this builder is not for the logged in user.
     */
    public function build(weight_calculator $weights, date_resolver $dates): summary {
        global $USER;
        if ($this->userid !== (int) $USER->id) {
            throw new \coding_exception('The summary can only be built for the logged in user');
        }

        $datesenabled = $dates->dates_enabled();
        $rows = $this->select_rows();
        $groups = [];
        $hasunknown = false;
        foreach ($rows as $row) {
            $result = $weights->for_item($this->classify()[$row->itemid]['item']);
            $row->weight = $result->percent;
            $row->extracredit = $result->extracredit;
            $row->dropgroupid = null;
            $row->duedate = null;
            if ($result->dropgroupid !== null) {
                $groupid = $result->dropgroupid;
                if (!array_key_exists($groupid, $groups)) {
                    $groups[$groupid] = $weights->drop_group($groupid);
                }
                if ($groups[$groupid] === null) {
                    // The group's weight is not known, so neither is the item's share.
                    $row->weight = null;
                } else {
                    $row->dropgroupid = $groupid;
                }
            }
            if ($row->weight === null) {
                $hasunknown = true;
            }
            if ($datesenabled) {
                $row->duedate = $dates->due_date($row->cm, $row->itemnumber);
            }
        }
        $groups = array_filter($groups);
        $rows = $this->order($rows, $datesenabled);

        $total = 0.0;
        foreach ($rows as $row) {
            if ($row->dropgroupid === null && !$row->extracredit && $row->weight !== null) {
                $total += $row->weight;
            }
        }
        $leftoutindrop = false;
        foreach ($groups as $groupid => $group) {
            $total += $group->percent;
            if ($this->has_left_out_items_in_category($groupid)) {
                $leftoutindrop = true;
            }
        }

        $reason = null;
        if ($rows && $hasunknown) {
            $reason = 'whatifunsupported';
        } else if ($rows && $leftoutindrop) {
            $reason = 'whatifhiddenindrop';
        }
        return new summary(
            $rows,
            $groups,
            $datesenabled,
            $rows && $reason === null,
            $reason,
            $total,
            $hasunknown,
            $weights->needs_regrade(),
        );
    }

    /**
     * Put rows in display order, keeping each drop group's items together at its first item's place.
     *
     * @param row[] $rows Rows.
     * @param bool $datesenabled Order by due date (undated last), else by gradebook order.
     * @return row[]
     */
    private function order(array $rows, bool $datesenabled): array {
        usort($rows, function (row $a, row $b) use ($datesenabled): int {
            if ($datesenabled && $a->duedate !== $b->duedate) {
                if ($a->duedate === null || $b->duedate === null) {
                    return $a->duedate === null ? 1 : -1;
                }
                return $a->duedate <=> $b->duedate;
            }
            return $a->sortorder <=> $b->sortorder;
        });

        $ordered = [];
        $placed = [];
        foreach ($rows as $row) {
            if ($row->dropgroupid === null) {
                $ordered[] = $row;
            } else if (!isset($placed[$row->dropgroupid])) {
                $placed[$row->dropgroupid] = true;
                foreach ($rows as $member) {
                    if ($member->dropgroupid === $row->dropgroupid) {
                        $ordered[] = $member;
                    }
                }
            }
        }
        return $ordered;
    }

    /**
     * The course's gradable items that can be rows, for the block settings.
     *
     * @param int $courseid Course id.
     * @return string[] Raw item names keyed by grade item id, in gradebook order.
     */
    public static function candidate_items(int $courseid): array {
        $items = array_filter(grade_item::fetch_all(['courseid' => $courseid]) ?: [], [self::class, 'is_candidate']);
        usort($items, fn($a, $b) => $a->sortorder <=> $b->sortorder);
        $names = [];
        foreach ($items as $item) {
            $names[(int) $item->id] = (string) $item->itemname;
        }
        return $names;
    }

    /**
     * Whether a grade item can be a row at all: an activity or manual item with a grade, not an outcome.
     *
     * @param grade_item $item Grade item.
     * @return bool
     */
    private static function is_candidate(grade_item $item): bool {
        if (!in_array($item->itemtype, ['mod', 'manual'], true) || !empty($item->outcomeid)) {
            return false;
        }
        return !in_array((int) $item->gradetype, [GRADE_TYPE_NONE, GRADE_TYPE_TEXT], true);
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
            if (!self::is_candidate($item)) {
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
            // A user who can see hidden activities gets the row flagged when students would not see the activity.
            if ($canviewhidden && !$hidden) {
                $hidden = !$cm->visible || $cm->is_stealth() || ($cm->available === false && $cm->availableinfo === '');
            }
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
            (int) $item->gradetype === GRADE_TYPE_SCALE,
        );
    }
}
