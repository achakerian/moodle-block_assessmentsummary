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
 * What the block shows to one user.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * The rows, drop groups and checks for one user in one course, ready for output.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary {
    /**
     * Constructor.
     *
     * @param row[] $rows Rows in display order; the items of a drop group are together, in order.
     * @param drop_group[] $groups Drop groups with at least one row, keyed by category id.
     * @param bool $datesenabled Whether the course shows activity dates.
     * @param bool $whatifavailable Whether the What-If can be offered (before the block's settings).
     * @param string|null $whatifreason Lang string id saying why not, when not available and there are rows.
     * @param float $weighttotal Sum of the known weights shown, without extra credit, each drop group once.
     * @param bool $hasunknownweights Whether any row's weight is unknown.
     * @param bool $weightsstale Whether the gradebook is waiting to be recalculated.
     */
    public function __construct(
        /** @var row[] Rows in display order. */
        public readonly array $rows,
        /** @var drop_group[] Drop groups keyed by category id. */
        public readonly array $groups,
        /** @var bool Whether the course shows activity dates. */
        public readonly bool $datesenabled,
        /** @var bool Whether the What-If can be offered. */
        public readonly bool $whatifavailable,
        /** @var string|null Lang string id saying why the What-If is not available. */
        public readonly ?string $whatifreason,
        /** @var float Sum of the known weights shown. */
        public readonly float $weighttotal,
        /** @var bool Whether any row's weight is unknown. */
        public readonly bool $hasunknownweights,
        /** @var bool Whether the gradebook is waiting to be recalculated. */
        public readonly bool $weightsstale,
    ) {
    }
}
