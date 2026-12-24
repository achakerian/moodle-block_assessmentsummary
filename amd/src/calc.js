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
 * The What-If arithmetic. No DOM, no imports, so it can be tested on its own.
 *
 * @module     block_assessmentsummary/calc
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Read a typed mark.
 *
 * @param {String} text What the student typed.
 * @returns {{value: (Number|null), error: Boolean}} Empty is not an error; anything but 0 to 100 is.
 */
export const parseMark = (text) => {
    const trimmed = String(text).trim();
    if (trimmed === '') {
        return {value: null, error: false};
    }
    if (!/^\d+(\.\d+)?$/.test(trimmed)) {
        return {value: null, error: true};
    }
    const value = Number(trimmed);
    if (value > 100) {
        return {value: null, error: true};
    }
    return {value, error: false};
};

/**
 * Work out the course total so far.
 *
 * @param {Object} payload The What-If payload: rows [{id, weight, extracredit, group}] and
 *     groups {id: {weight, droplow, itemcount}}.
 * @param {Object} marks Marks (0 to 100) by row id, for valid filled boxes only.
 * @returns {{earned: Number, attempted: Number, percent: (Number|null), remaining: Number}} Unrounded.
 */
export const compute = (payload, marks) => {
    let earned = 0;
    let attempted = 0;
    let remaining = 0;
    const filledByGroup = {};

    payload.rows.forEach((row) => {
        const filled = Object.prototype.hasOwnProperty.call(marks, row.id);
        if (row.group !== null && row.group !== undefined) {
            if (filled) {
                (filledByGroup[row.group] = filledByGroup[row.group] || []).push(marks[row.id]);
            }
            return;
        }
        if (row.extracredit) {
            if (filled) {
                earned += marks[row.id] / 100 * row.weight;
            }
        } else if (filled) {
            earned += marks[row.id] / 100 * row.weight;
            attempted += row.weight;
        } else {
            remaining += row.weight;
        }
    });

    Object.keys(payload.groups).forEach((id) => {
        const group = payload.groups[id];
        const k = group.itemcount - group.droplow;
        if (k <= 0) {
            return;
        }
        const filled = (filledByGroup[id] || []).slice().sort((a, b) => b - a);
        const kept = filled.length <= k ? filled : filled.slice(0, k);
        const sum = kept.reduce((total, mark) => total + mark, 0);
        earned += group.weight * sum / 100 / k;
        attempted += group.weight * kept.length / k;
        remaining += group.weight * (k - kept.length) / k;
    });

    return {earned, attempted, percent: attempted > 0 ? earned / attempted * 100 : null, remaining};
};

/**
 * Format a number like the PHP side: "." as the separator, one decimal place, trailing ".0" dropped.
 *
 * @param {Number} value Number.
 * @returns {String}
 */
export const formatNumber = (value) => {
    // Pre-round the way PHP does, so 0.35 gives 0.4 and not 0.3.
    const rounded = Math.round(Number((value * 10).toPrecision(15))) / 10;
    return rounded.toFixed(1).replace(/\.0$/, '').replace(/^-0$/, '0');
};
