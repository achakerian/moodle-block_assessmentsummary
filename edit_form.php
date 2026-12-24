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
 * Settings form for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Per-instance settings: title, weights, What-If and items to leave out.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_assessmentsummary_edit_form extends block_edit_form {
    /**
     * Add the block's own fields.
     *
     * @param MoodleQuickForm $mform The form.
     */
    protected function specific_definition($mform) {
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement('text', 'config_title', get_string('configtitle', 'block_assessmentsummary'));
        $mform->setType('config_title', PARAM_TEXT);
        $mform->setDefault('config_title', get_string('defaulttitle', 'block_assessmentsummary'));

        $mform->addElement('advcheckbox', 'config_showweights', get_string('configshowweights', 'block_assessmentsummary'));
        $mform->setDefault('config_showweights', 1);

        $mform->addElement('advcheckbox', 'config_showwhatif', get_string('configshowwhatif', 'block_assessmentsummary'));
        $mform->setDefault('config_showwhatif', 1);

        $context = context_course::instance($this->page->course->id);
        $options = [];
        foreach (\block_assessmentsummary\local\row_builder::candidate_items($this->page->course->id) as $id => $name) {
            $options[$id] = format_string($name, true, ['context' => $context]);
        }
        $mform->addElement(
            'autocomplete',
            'config_excludeditems',
            get_string('configexcludeditems', 'block_assessmentsummary'),
            $options,
            ['multiple' => true]
        );
        $mform->setType('config_excludeditems', PARAM_INT);
    }
}
