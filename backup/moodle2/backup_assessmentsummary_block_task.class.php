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
 * Backup task for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the block instance and its configuration; the restore side remaps the grade item ids.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assessmentsummary_block_task extends backup_block_task {
    /**
     * No settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * No steps of its own.
     */
    protected function define_my_steps() {
    }

    /**
     * The block has no file areas.
     *
     * @return array
     */
    public function get_fileareas() {
        return [];
    }

    /**
     * No config values need encoding.
     *
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return [];
    }

    /**
     * The block holds no links to encode.
     *
     * @param string $content Content.
     * @return string
     */
    public static function encode_content_links($content) {
        return $content;
    }
}
