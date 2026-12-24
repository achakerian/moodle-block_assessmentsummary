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
 * Behat steps for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @category   test
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat steps for the assessment summary block.
 *
 * @package    block_assessmentsummary
 * @category   test
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_assessmentsummary extends behat_base {
    /**
     * Checks the table is no wider than the block that holds it.
     *
     * @Then /^the assessment summary table should fit inside its block$/
     * @throws ExpectationException
     */
    public function the_assessment_summary_table_should_fit_inside_its_block(): void {
        $this->require_javascript();
        $js = "return (function() {
            var table = document.querySelector('.block_assessmentsummary .block_assessmentsummary-table');
            var block = document.querySelector('.block_assessmentsummary');
            return JSON.stringify({table: table.scrollWidth, block: block.clientWidth});
        })();";
        $sizes = json_decode($this->evaluate_script($js), true);
        if ($sizes['table'] > $sizes['block']) {
            throw new ExpectationException(
                "The table is {$sizes['table']}px wide but its block is {$sizes['block']}px",
                $this->getSession()
            );
        }
    }
}
