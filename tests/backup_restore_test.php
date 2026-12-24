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
 * Tests that the left-out items survive backup, restore and import.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary;

use block_assessmentsummary\local\row_builder;

/**
 * Backup and restore tests for the block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_assessmentsummary_block_task
 * @covers     \backup_assessmentsummary_block_task
 */
final class backup_restore_test extends \advanced_testcase {
    /** @var \stdClass Source course. */
    private $course;
    /** @var \grade_item[] Source items by name. */
    private $items = [];

    /**
     * Source course with two activity items and a manual item.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->backup_database_logger_level = \backup::LOG_NONE;
        $CFG->backup_error_log_logger_level = \backup::LOG_NONE;

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        foreach (['Quiz 1', 'Project report'] as $name) {
            $mod = $gen->create_module('assign', ['course' => $this->course->id, 'name' => $name]);
            $this->items[$name] = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
                'iteminstance' => $mod->id]);
        }
        $this->items['Final exam'] = $this->manual_item($this->course, 'Final exam');
    }

    /**
     * Create a manual grade item.
     *
     * @param \stdClass $course Course.
     * @param string $name Item name.
     * @return \grade_item
     */
    private function manual_item(\stdClass $course, string $name): \grade_item {
        $item = new \grade_item([
            'courseid' => $course->id,
            'itemtype' => 'manual',
            'itemname' => $name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => 100,
        ], false);
        $item->insert();
        return $item;
    }

    /**
     * Add the block to the source course.
     *
     * @param array $excluded Excluded grade item ids.
     */
    private function add_block(array $excluded): void {
        $config = (object) ['title' => 'My summary', 'excludeditems' => $excluded];
        $this->getDataGenerator()->create_block('assessmentsummary', [
            'parentcontextid' => \context_course::instance($this->course->id)->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize($config)),
        ]);
    }

    /**
     * Back the source course up and restore it into a new, empty course.
     *
     * @param string $mode 'general' (restore to a new course) or 'import'.
     * @param bool $activities Whether activities (and so the gradebook) are included.
     * @return \stdClass The new course.
     */
    private function round_trip(string $mode, bool $activities = true): \stdClass {
        global $CFG, $USER;
        $CFG->keeptempdirectoriesonbackup = true;
        $import = $mode === 'import';
        $backupmode = $import ? \backup::MODE_IMPORT : \backup::MODE_GENERAL;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $backupmode,
            $USER->id
        );
        if (!$activities) {
            $bc->get_plan()->get_setting('activities')->set_value(false);
        }
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $new = $this->getDataGenerator()->create_course();
        if ($import) {
            $target = \backup::TARGET_EXISTING_ADDING;
        } else {
            $target = \backup::TARGET_NEW_COURSE;
            $new = (object) ['id' => \restore_dbops::create_new_course('Copy', 'copy1', $new->category)];
        }
        $rc = new \restore_controller($backupid, $new->id, \backup::INTERACTIVE_NO, $backupmode, $USER->id, $target);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return get_course($new->id);
    }

    /**
     * The restored block's config in a course.
     *
     * @param \stdClass $course Course.
     * @return \stdClass
     */
    private function block_config(\stdClass $course): \stdClass {
        global $DB;
        $context = \context_course::instance($course->id);
        $instance = $DB->get_record(
            'block_instances',
            ['blockname' => 'assessmentsummary', 'parentcontextid' => $context->id],
            '*',
            MUST_EXIST
        );
        return unserialize_object(base64_decode($instance->configdata));
    }

    /**
     * Data provider: restore and import.
     *
     * @return array
     */
    public static function modes_provider(): array {
        return [
            'restore to a new course' => ['general'],
            'import into an existing course' => ['import'],
        ];
    }

    /**
     * The left-out item follows its new grade item id.
     *
     * @dataProvider modes_provider
     * @param string $mode 'general' or 'import'.
     */
    public function test_excluded_items_follow_restore(string $mode): void {
        global $DB;
        $this->add_block([(int) $this->items['Project report']->id]);

        $new = $this->round_trip($mode);

        $newitem = $DB->get_record(
            'grade_items',
            ['courseid' => $new->id, 'itemtype' => 'mod', 'itemname' => 'Project report'],
            '*',
            MUST_EXIST
        );
        $config = $this->block_config($new);
        $this->assertEquals([(int) $newitem->id], array_map('intval', $config->excludeditems));
        $this->assertNotEquals((int) $this->items['Project report']->id, (int) $newitem->id);
        $this->assertSame('My summary', $config->title);

        $student = $this->getDataGenerator()->create_and_enrol($new, 'student');
        $rows = (new row_builder($new, (int) $student->id, $config->excludeditems))->select_rows();
        $names = array_map(fn($r) => $r->name, $rows);
        $this->assertCount(2, $names);
        $this->assertNotContains('Project report', $names);
    }

    /**
     * A left-out manual item follows its new id too.
     *
     * @dataProvider modes_provider
     * @param string $mode 'general' or 'import'.
     */
    public function test_excluded_manual_item_follows_restore(string $mode): void {
        global $DB;
        $this->add_block([(int) $this->items['Final exam']->id]);

        $new = $this->round_trip($mode);

        $newitem = $DB->get_record(
            'grade_items',
            ['courseid' => $new->id, 'itemtype' => 'manual', 'itemname' => 'Final exam'],
            '*',
            MUST_EXIST
        );
        $this->assertEquals([(int) $newitem->id], array_map('intval', $this->block_config($new)->excludeditems));
    }

    /**
     * Ids with no matching restored item are dropped, never left pointing at someone else's item.
     *
     * @dataProvider modes_provider
     * @param string $mode 'general' or 'import'.
     */
    public function test_unmapped_ids_dropped(string $mode): void {
        $gone = $this->manual_item($this->course, 'Gone');
        $goneid = (int) $gone->id;
        $gone->delete();
        $this->add_block([$goneid, 987654]);

        $new = $this->round_trip($mode);

        $config = $this->block_config($new);
        $this->assertSame([], array_values((array) $config->excludeditems));
        $this->assertSame('My summary', $config->title);
    }

    /**
     * Without activities there is no gradebook to map to, so the list is emptied.
     */
    public function test_no_gradebook_restored_drops_the_list(): void {
        $this->add_block([(int) $this->items['Final exam']->id]);

        $new = $this->round_trip('general', false);

        $this->assertSame([], array_values((array) $this->block_config($new)->excludeditems));
    }

    /**
     * A block with no left-out items restores untouched.
     */
    public function test_block_without_exclusions_restores(): void {
        $this->add_block([]);

        $new = $this->round_trip('general');

        $this->assertSame([], array_values((array) $this->block_config($new)->excludeditems));
    }
}
