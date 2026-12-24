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
 * Tests for the What-If calculation.
 *
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import {parseMark, compute, formatNumber} from '../../amd/src/calc.js';

const row = (id, weight, extra = {}) => ({id, weight, extracredit: false, group: null, ...extra});
const scope = () => ({rows: [row(1, 10), row(2, 40), row(3, 50)], groups: {}});
const dropGroup = () => ({
    rows: [row(5, 0, {group: 7}), row(6, 0, {group: 7}), row(8, 0, {group: 7})],
    groups: {7: {weight: 30, droplow: 1, itemcount: 3}},
});
const near = (actual, expected) => assert.ok(Math.abs(actual - expected) < 1e-9, `${actual} != ${expected}`);

test('scope example', () => {
    const r = compute(scope(), {1: 85, 2: 70});
    near(r.earned, 36.5);
    near(r.attempted, 50);
    near(r.percent, 73);
    near(r.remaining, 50);
});

test('nothing filled', () => {
    const r = compute(scope(), {});
    assert.equal(r.earned, 0);
    assert.equal(r.attempted, 0);
    assert.equal(r.percent, null);
    near(r.remaining, 100);
});

test('extra credit adds to earned only', () => {
    const p = scope();
    p.rows.push(row(4, 10, {extracredit: true}));
    const r = compute(p, {1: 85, 2: 70, 4: 50});
    near(r.earned, 41.5);
    near(r.attempted, 50);
    near(r.remaining, 50);
});

test('unfilled extra credit is never remaining', () => {
    const p = scope();
    p.rows.push(row(4, 10, {extracredit: true}));
    near(compute(p, {}).remaining, 100);
});

test('zero weight only', () => {
    const r = compute({rows: [row(1, 0)], groups: {}}, {1: 80});
    assert.equal(r.attempted, 0);
    assert.equal(r.percent, null);
});

test('drop lowest, all filled', () => {
    const r = compute(dropGroup(), {5: 50, 6: 80, 8: 90});
    near(r.earned, 25.5);
    near(r.attempted, 30);
    near(r.remaining, 0);
});

test('drop lowest, not enough filled to drop', () => {
    const r = compute(dropGroup(), {5: 50});
    near(r.earned, 7.5);
    near(r.attempted, 15);
    near(r.remaining, 15);
});

test('parseMark', () => {
    assert.deepEqual(parseMark(' 85 '), {value: 85, error: false});
    assert.deepEqual(parseMark(''), {value: null, error: false});
    assert.deepEqual(parseMark('   '), {value: null, error: false});
    for (const bad of ['85,5', 'abc', '-1', '101', '100.5', '.5', '5.']) {
        assert.deepEqual(parseMark(bad), {value: null, error: true}, bad);
    }
    assert.deepEqual(parseMark('100'), {value: 100, error: false});
    assert.deepEqual(parseMark('0'), {value: 0, error: false});
    assert.deepEqual(parseMark('72.5'), {value: 72.5, error: false});
});

test('formatNumber matches the PHP formatter', () => {
    assert.equal(formatNumber(36.5), '36.5');
    assert.equal(formatNumber(73), '73');
    assert.equal(formatNumber(50.0), '50');
    assert.equal(formatNumber(12.25), '12.3');
    assert.equal(formatNumber(0), '0');
    assert.equal(formatNumber(66.666666), '66.7');
    assert.equal(formatNumber(99.96), '100');
});
