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
 * The What-If calculator: the student types marks, the page works out the course total.
 *
 * Everything happens in the browser. Nothing typed is sent or stored anywhere.
 *
 * @module     block_assessmentsummary/whatif
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_strings as getStrings} from 'core/str';
import {parseMark, compute, formatNumber} from 'block_assessmentsummary/calc';

const COMPONENT = 'block_assessmentsummary';

/**
 * Wire up the calculator.
 *
 * @param {String} rootId Id of the block's root element, which carries the payload in data-whatif.
 */
export const init = async(rootId) => {
    const root = document.getElementById(rootId);
    if (!root) {
        return;
    }
    const payload = JSON.parse(root.dataset.whatif);
    // The numbers are put in by this script, so the strings are fetched with placeholders.
    const [prompt, total, totalNoPercent, remaining] = await getStrings([
        {key: 'whatifprompt', component: COMPONENT},
        {key: 'whatiftotal', component: COMPONENT, param: {earned: '{earned}', attempted: '{attempted}', percent: '{percent}'}},
        {key: 'whatiftotalnopercent', component: COMPONENT, param: {earned: '{earned}', attempted: '{attempted}'}},
        {key: 'whatifremaining', component: COMPONENT, param: '{remaining}'},
    ]);
    const totalRegion = root.querySelector('[data-region="whatif-total"]');
    const remainingRegion = root.querySelector('[data-region="whatif-remaining"]');
    const fill = (template, values) => template.replace(/\{(\w+)\}/g, (match, name) => values[name]);

    const update = () => {
        const marks = {};
        root.querySelectorAll('[data-region="whatif-box"]').forEach((box) => {
            const error = document.getElementById(box.dataset.errorid);
            const result = parseMark(box.value);
            box.setAttribute('aria-invalid', result.error ? 'true' : 'false');
            if (result.error) {
                box.setAttribute('aria-describedby', box.dataset.errorid);
            } else {
                box.removeAttribute('aria-describedby');
            }
            if (error) {
                error.hidden = !result.error;
            }
            if (result.value !== null) {
                marks[box.dataset.itemid] = result.value;
            }
        });
        if (Object.keys(marks).length === 0) {
            totalRegion.textContent = prompt;
            remainingRegion.textContent = '';
            return;
        }
        const result = compute(payload, marks);
        if (result.attempted === 0) {
            // Only extra credit so far: no total to show against nothing attempted.
            totalRegion.textContent = prompt;
            remainingRegion.textContent = '';
            return;
        }
        const values = {
            earned: formatNumber(result.earned),
            attempted: formatNumber(result.attempted),
            percent: result.percent === null ? '' : formatNumber(result.percent),
        };
        totalRegion.textContent = fill(result.percent === null ? totalNoPercent : total, values);
        remainingRegion.textContent = fill(remaining, {remaining: formatNumber(result.remaining)});
    };

    root.addEventListener('input', (event) => {
        if (event.target.matches('[data-region="whatif-box"]')) {
            update();
        }
    });
};
