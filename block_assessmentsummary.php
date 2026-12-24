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
 * Assessment summary block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Assessment summary block class.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_assessmentsummary extends block_base {
    /**
     * Sets the block title.
     */
    public function init(): void {
        $this->title = get_string('pluginname', 'block_assessmentsummary');
    }

    /**
     * Where the block can be added: course pages only.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return ['course-view' => true, 'all' => false];
    }

    /**
     * Only one instance per course.
     *
     * @return bool
     */
    public function instance_allow_multiple(): bool {
        return false;
    }

    /**
     * No site-wide settings.
     *
     * @return bool
     */
    public function has_config(): bool {
        return false;
    }

    /**
     * Instances can be configured.
     *
     * @return bool
     */
    public function instance_allow_config(): bool {
        return true;
    }

    /**
     * Sets the title from the instance settings.
     */
    public function specialization(): void {
        $title = trim((string) ($this->config->title ?? ''));
        if ($title === '') {
            $this->title = get_string('defaulttitle', 'block_assessmentsummary');
        } else {
            $this->title = format_string($title, true, ['context' => $this->context]);
        }
    }

    /**
     * The summary table for the logged in user.
     *
     * Students get empty content when there is nothing to show, so Moodle hides the block.
     *
     * @return stdClass
     */
    public function get_content() {
        global $USER;

        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        $course = $this->page->course;
        if (empty($course->id) || $course->id == SITEID) {
            return $this->content;
        }
        $context = context_course::instance($course->id);
        $config = $this->config ?? new stdClass();
        $excluded = (array) ($config->excludeditems ?? []);

        // Everything is built for the logged in user: their own visibility and their own dates.
        $userid = (int) $USER->id;
        $builder = new \block_assessmentsummary\local\row_builder($course, $userid, $excluded);
        $summary = $builder->build(
            new \block_assessmentsummary\local\weight_calculator((int) $course->id),
            new \block_assessmentsummary\local\date_resolver($course, $userid),
        );
        $canmanage = has_capability('moodle/grade:manage', $context);

        if (!$summary->rows) {
            if ($canmanage) {
                $this->content->text = html_writer::tag('p', get_string('noitems', 'block_assessmentsummary'));
            }
            return $this->content;
        }

        $renderable = new \block_assessmentsummary\output\summary_block($summary, $config, $context, $canmanage);
        $output = $this->page->get_renderer('core');
        $this->content->text = $output->render_from_template(
            'block_assessmentsummary/summary',
            $renderable->export_for_template($output)
        );
        return $this->content;
    }
}
