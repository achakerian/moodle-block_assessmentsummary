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
 * Restore task for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the block and points its left-out list at the restored grade items.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assessmentsummary_block_task extends restore_block_task {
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
     * No config values need decoding.
     *
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return [];
    }

    /**
     * Replace the old grade item ids in the left-out list with the restored ones.
     *
     * This must run after the whole plan: the block is restored before the gradebook, so the
     * grade item mappings only exist once every task has been executed. Ids with no mapping
     * (the item was not restored) are dropped.
     */
    public function after_restore() {
        global $DB;

        $blockid = $this->get_blockid();
        $configdata = $DB->get_field('block_instances', 'configdata', ['id' => $blockid]);
        if (!$configdata) {
            return;
        }
        $config = $this->decode_configdata($configdata);
        if (!isset($config->excludeditems)) {
            return;
        }

        $newids = [];
        foreach ((array) $config->excludeditems as $oldid) {
            $mapping = restore_dbops::get_backup_ids_record($this->get_restoreid(), 'grade_item', (int) $oldid);
            if ($mapping && !empty($mapping->newitemid)) {
                $newids[] = (int) $mapping->newitemid;
            }
        }
        $config->excludeditems = array_values(array_unique($newids));
        $DB->set_field('block_instances', 'configdata', base64_encode(serialize($config)), ['id' => $blockid]);
    }

    /**
     * The block holds no content with links.
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [];
    }

    /**
     * The block holds no content with links.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [];
    }
}
