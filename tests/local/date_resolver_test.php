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
 * Tests for due dates.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * Tests for the date resolver.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_assessmentsummary\local\date_resolver
 */
final class date_resolver_test extends \advanced_testcase {
    /** @var int A fixed base timestamp well in the future. */
    private const BASE = 2000000000;

    /** @var \stdClass Course. */
    private $course;
    /** @var \stdClass First student. */
    private $student1;
    /** @var \stdClass Second student. */
    private $student2;

    /**
     * Create a course with two enrolled students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['showactivitydates' => 1]);
        $this->student1 = $gen->create_and_enrol($this->course, 'student');
        $this->student2 = $gen->create_and_enrol($this->course, 'student');
    }

    /**
     * Build a resolver for a user, as that user (Moodle applies overrides for the logged in user).
     *
     * @param \stdClass $user The user.
     * @return date_resolver
     */
    private function resolver_for(\stdClass $user): date_resolver {
        $this->setUser($user);
        return new date_resolver(get_course($this->course->id), (int) $user->id);
    }

    /**
     * Get the course module for an activity as the given user sees it.
     *
     * @param \stdClass $user The user.
     * @param string $modname Module name.
     * @param \stdClass $instance Activity instance.
     * @return \cm_info
     */
    private function cm_for(\stdClass $user, string $modname, \stdClass $instance): \cm_info {
        $this->setUser($user);
        return get_fast_modinfo($this->course, $user->id)->get_cm(get_coursemodule_from_instance($modname, $instance->id)->id);
    }

    /**
     * An assignment's due date comes through.
     */
    public function test_assign_due_date(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'duedate' => self::BASE]);
        $cm = $this->cm_for($this->student1, 'assign', $assign);
        $this->assertSame(self::BASE, $this->resolver_for($this->student1)->due_date($cm, 0));
    }

    /**
     * A user override on a quiz applies to that student only.
     */
    public function test_quiz_user_override(): void {
        global $DB;
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'timeclose' => self::BASE]);
        $DB->insert_record('quiz_overrides', [
            'quiz' => $quiz->id, 'userid' => $this->student1->id, 'timeclose' => self::BASE + DAYSECS,
        ]);
        $cm1 = $this->cm_for($this->student1, 'quiz', $quiz);
        $this->assertSame(self::BASE + DAYSECS, $this->resolver_for($this->student1)->due_date($cm1, 0));
        $cm2 = $this->cm_for($this->student2, 'quiz', $quiz);
        $this->assertSame(self::BASE, $this->resolver_for($this->student2)->due_date($cm2, 0));
    }

    /**
     * An assignment extension shows for the extended student only.
     */
    public function test_assign_extension_only_for_that_student(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'duedate' => self::BASE]);
        $DB->insert_record('assign_user_flags', [
            'userid' => $this->student1->id, 'assignment' => $assign->id,
            'extensionduedate' => self::BASE + 2 * DAYSECS,
        ]);
        $cm1 = $this->cm_for($this->student1, 'assign', $assign);
        $this->assertSame(self::BASE + 2 * DAYSECS, $this->resolver_for($this->student1)->due_date($cm1, 0));
        $cm2 = $this->cm_for($this->student2, 'assign', $assign);
        $this->assertSame(self::BASE, $this->resolver_for($this->student2)->due_date($cm2, 0));
    }

    /**
     * A workshop's two grade items carry its two dates.
     */
    public function test_workshop_two_items_two_dates(): void {
        $this->setAdminUser();
        $workshop = $this->getDataGenerator()->create_module('workshop', [
            'course' => $this->course->id,
            'submissionstart' => self::BASE - DAYSECS,
            'submissionend' => self::BASE,
            'assessmentstart' => self::BASE,
            'assessmentend' => self::BASE + 7 * DAYSECS,
        ]);
        $cm = $this->cm_for($this->student1, 'workshop', $workshop);
        $resolver = $this->resolver_for($this->student1);
        $this->assertSame(self::BASE, $resolver->due_date($cm, 0));
        $this->assertSame(self::BASE + 7 * DAYSECS, $resolver->due_date($cm, 1));
    }

    /**
     * Manual items have no activity and so no date.
     */
    public function test_manual_item_no_date(): void {
        $this->assertNull($this->resolver_for($this->student1)->due_date(null, 0));
    }

    /**
     * An activity with no due date gives null.
     */
    public function test_activity_without_due_date(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'duedate' => 0]);
        $cm = $this->cm_for($this->student1, 'assign', $assign);
        $this->assertNull($this->resolver_for($this->student1)->due_date($cm, 0));
    }

    /**
     * When the course hides activity dates, no dates are given.
     */
    public function test_dates_disabled(): void {
        global $DB;
        $DB->set_field('course', 'showactivitydates', 0, ['id' => $this->course->id]);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'duedate' => self::BASE]);
        $cm = $this->cm_for($this->student1, 'assign', $assign);
        $resolver = $this->resolver_for($this->student1);
        $this->assertFalse($resolver->dates_enabled());
        $this->assertNull($resolver->due_date($cm, 0));
    }

    /**
     * A resolver cannot be built for anyone but the logged in user.
     */
    public function test_other_user_refused(): void {
        $this->setUser($this->student1);
        $this->expectException(\coding_exception::class);
        new date_resolver(get_course($this->course->id), (int) $this->student2->id);
    }
}
