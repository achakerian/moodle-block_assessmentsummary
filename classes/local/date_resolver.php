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
 * Works out a user's own due date for a gradebook item.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\local;

/**
 * Reads due dates from Moodle's own activity dates, which already include overrides.
 *
 * Moodle applies a user's overrides for the logged in user, so the course module must come from
 * that user's course info. Only ever reads data belonging to the user given to the constructor.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class date_resolver {
    /** @var array Date id used as the due date, by module name and grade item number. */
    private const DATE_IDS = [
        'assign' => [0 => 'duedate'],
        'quiz' => [0 => 'timeclose'],
        'lesson' => [0 => 'deadline'],
        'workshop' => [0 => 'submissionend', 1 => 'assessmentend'],
        'forum' => [0 => 'duedate', 1 => 'duedate'],
        'scorm' => [0 => 'timeclose'],
        'data' => [0 => 'timeavailableto'],
    ];

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param int $userid The user whose dates are wanted.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course,
        /** @var int The user whose dates are wanted. */
        private readonly int $userid,
    ) {
    }

    /**
     * Whether the course shows activity dates.
     *
     * @return bool
     */
    public function dates_enabled(): bool {
        return !empty($this->course->showactivitydates);
    }

    /**
     * The user's due date for a grade item, or null if there is none to show.
     *
     * @param \cm_info|null $cm Course module, null for manual items.
     * @param int $itemnumber Grade item number.
     * @return int|null Timestamp.
     */
    public function due_date(?\cm_info $cm, int $itemnumber): ?int {
        global $DB;

        if ($cm === null || !$this->dates_enabled()) {
            return null;
        }
        $dataid = self::DATE_IDS[$cm->modname][$itemnumber] ?? null;
        if ($dataid === null) {
            return null;
        }

        $due = null;
        foreach (\core\activity_dates::get_dates_for_module($cm, $this->userid) as $date) {
            if (($date['dataid'] ?? null) === $dataid && !empty($date['timestamp'])) {
                $due = (int) $date['timestamp'];
                break;
            }
        }
        if ($due === null) {
            return null;
        }

        // Assignment extensions are not part of the activity dates: read this user's only.
        if ($cm->modname === 'assign') {
            $extension = (int) $DB->get_field('assign_user_flags', 'extensionduedate', [
                'assignment' => $cm->instance,
                'userid' => $this->userid,
            ]);
            if ($extension > $due) {
                $due = $extension;
            }
        }
        return $due;
    }
}
