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
 * The weight of one grade item.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * An item's share of the course total.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class weight_result {
    /**
     * Constructor.
     *
     * @param float|null $percent Share of the course total, 0 to 100; null when unknown.
     * @param bool $extracredit True if the item counts as extra credit.
     * @param int|null $dropgroupid Id of the applied drop-lowest category directly containing the item.
     */
    public function __construct(
        /** @var float|null Share of the course total, 0 to 100; null when unknown. */
        public readonly ?float $percent,
        /** @var bool True if the item counts as extra credit. */
        public readonly bool $extracredit = false,
        /** @var int|null Id of the applied drop-lowest category directly containing the item. */
        public readonly ?int $dropgroupid = null,
    ) {
    }
}
