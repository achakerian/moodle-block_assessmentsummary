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
 * Strings for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['assessmentsummary:addinstance'] = 'Add a new assessment summary block';
$string['assessmentsummary:myaddinstance'] = 'Add a new assessment summary block to the Dashboard';
$string['colassessment'] = 'Assessment';
$string['coldue'] = 'Due';
$string['colweight'] = 'Weight';
$string['colwhatif'] = 'What if I get…';
$string['configexcludeditems'] = 'Items to leave out';
$string['configshowweights'] = 'Show weights';
$string['configshowwhatif'] = 'Show What-If calculator';
$string['configtitle'] = 'Block title';
$string['defaulttitle'] = 'Assessments';
$string['droplowest'] = 'Lowest {$a} dropped';
$string['extracredit'] = 'Extra credit';
$string['hiddenfromstudents'] = 'Hidden from students';
$string['nodate'] = 'No date set';
$string['noitems'] = 'No graded items in this course yet.';
$string['pluginname'] = 'Assessment summary';
$string['privacy:metadata'] = 'The assessment summary block does not store any personal data.';
$string['strftimedue'] = '%a %d %b';
$string['warningstale'] = 'Some weights will show once the gradebook has been recalculated. Open Gradebook setup to recalculate.';
$string['warningtotal'] = 'The weights shown add up to {$a}%, not 100%. Check Gradebook setup.';
$string['warningunknown'] = 'Some weights cannot be shown because of how this course\'s gradebook is set up (for example, an unsupported grading method, a calculated total, or a \'keep highest\' rule). Only natural and weighted mean without these are supported.';
$string['whatifhiddenindrop'] = 'The What-If calculator is not shown to students because a category with lowest grades dropped contains items they cannot see.';
$string['whatifinvalid'] = 'Enter a number from 0 to 100.';
$string['whatiflabel'] = 'Mark for {$a}, as a percentage';
$string['whatifnote'] = 'An estimate only. Your unit guide and final results are the official record.';
$string['whatifprompt'] = 'Type a mark to see your total.';
$string['whatifremaining'] = 'Still to come: {$a}%';
$string['whatiftotal'] = 'Course total so far: {$a->earned} / {$a->attempted} ({$a->percent}%)';
$string['whatiftotalnopercent'] = 'Course total so far: {$a->earned} / {$a->attempted}';
$string['whatifunsupported'] = 'The What-If calculator is not shown because some weights cannot be shown.';
