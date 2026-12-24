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
 * One assessment row.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * A gradebook item the user may see, with data filled in by later steps.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class row {
    /** @var float|null Weight as a percentage of the course total, null if unknown. */
    public ?float $weight = null;
    /** @var bool Whether the item is extra credit. */
    public bool $extracredit = false;
    /** @var int|null Id of the drop-lowest group this row belongs to. */
    public ?int $dropgroupid = null;
    /** @var int|null Due date timestamp, if any. */
    public ?int $duedate = null;

    /**
     * Constructor.
     *
     * @param int $itemid Grade item id.
     * @param string $name Raw item name.
     * @param \moodle_url|null $url Link to the activity, null when not linkable.
     * @param bool $hiddenfromstudents True if students would not see this item.
     * @param int $sortorder Gradebook sort order.
     * @param int|null $categoryid Parent grade category id.
     * @param int $itemnumber Grade item number.
     * @param \cm_info|null $cm Course module, null for manual items.
     * @param bool $isscale True if the item is graded on a scale (no What-If box).
     */
    public function __construct(
        /** @var int Grade item id. */
        public readonly int $itemid,
        /** @var string Raw item name. */
        public readonly string $name,
        /** @var \moodle_url|null Link to the activity. */
        public readonly ?\moodle_url $url,
        /** @var bool True if students would not see this item. */
        public readonly bool $hiddenfromstudents,
        /** @var int Gradebook sort order. */
        public readonly int $sortorder,
        /** @var int|null Parent grade category id. */
        public readonly ?int $categoryid,
        /** @var int Grade item number. */
        public readonly int $itemnumber,
        /** @var \cm_info|null Course module. */
        public readonly ?\cm_info $cm,
        /** @var bool True if the item is graded on a scale. */
        public readonly bool $isscale = false,
    ) {
    }
}
