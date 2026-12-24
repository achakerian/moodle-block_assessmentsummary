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
 * A drop-lowest category.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * A category whose lowest grades Moodle drops.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class drop_group {
    /**
     * Constructor.
     *
     * @param int $categoryid Grade category id.
     * @param string $name Category name.
     * @param float $percent The category's share of the course total, 0 to 100.
     * @param int $droplow Number of lowest grades dropped.
     * @param int $itemcount Number of items Moodle aggregates in the category, for every user.
     */
    public function __construct(
        /** @var int Grade category id. */
        public readonly int $categoryid,
        /** @var string Category name. */
        public readonly string $name,
        /** @var float The category's share of the course total, 0 to 100. */
        public readonly float $percent,
        /** @var int Number of lowest grades dropped. */
        public readonly int $droplow,
        /** @var int Number of items Moodle aggregates in the category, for every user. */
        public readonly int $itemcount,
    ) {
    }
}
