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
 * Renderable for the summary table.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_assessmentsummary\output;

use block_assessmentsummary\local\row;
use block_assessmentsummary\local\summary;

/**
 * Turns a summary and the block's settings into template data and the What-If payload.
 *
 * @package    block_assessmentsummary
 * @copyright  2026 Aaron Chakerian
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary_block implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param summary $summary What to show, built for the logged in user.
     * @param \stdClass $config Block instance settings (title, showweights, showwhatif); missing ones take defaults.
     * @param \context_course $context Course context.
     * @param bool $canmanage Whether the user has moodle/grade:manage (sees the warning and reasons).
     */
    public function __construct(
        /** @var summary What to show. */
        private readonly summary $summary,
        /** @var \stdClass Block instance settings. */
        private readonly \stdClass $config,
        /** @var \context_course Course context. */
        private readonly \context_course $context,
        /** @var bool Whether the user manages grades. */
        private readonly bool $canmanage,
    ) {
    }

    /**
     * Format a number for display: one decimal place, trailing ".0" dropped.
     *
     * Not localised, so the What-If script can format its totals the same way.
     *
     * @param float $value Number.
     * @return string
     */
    public static function format_number(float $value): string {
        return format_float($value, 1, false, true);
    }

    /**
     * Data for templates/summary.mustache.
     *
     * @param \renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $showweights = $this->setting('showweights');
        $whatifsetting = $showweights && $this->setting('showwhatif');
        $hasbox = false;
        foreach ($this->summary->rows as $row) {
            $hasbox = $hasbox || !$row->isscale;
        }
        // Nothing to type a mark into means nothing to calculate.
        $showwhatif = $whatifsetting && $this->summary->whatifavailable && $hasbox;
        $datesenabled = $this->summary->datesenabled;

        $rows = [];
        $payloadrows = [];
        $payloadgroups = [];
        $currentgroup = null;
        foreach ($this->summary->rows as $row) {
            if ($row->dropgroupid !== null && $row->dropgroupid !== $currentgroup) {
                $group = $this->summary->groups[$row->dropgroupid];
                $rows[] = [
                    'islabel' => true,
                    'groupid' => $group->categoryid,
                    'name' => $this->format_name($group->name),
                    'hasweight' => true,
                    'weight' => self::format_number($group->percent),
                    'droplowest' => get_string('droplowest', 'block_assessmentsummary', $group->droplow),
                    'hasbox' => false,
                ];
                $payloadgroups[(string) $group->categoryid] = [
                    'weight' => $group->percent,
                    'droplow' => $group->droplow,
                    'itemcount' => $group->itemcount,
                ];
            }
            $currentgroup = $row->dropgroupid;
            $rows[] = $this->export_row($row, $datesenabled);
            $payloadrows[] = [
                'id' => $row->itemid,
                'weight' => $row->weight,
                'extracredit' => $row->extracredit,
                'group' => $row->dropgroupid,
            ];
        }

        $whatifjson = '';
        if ($showwhatif) {
            $whatifjson = json_encode(
                ['rows' => $payloadrows, 'groups' => (object) $payloadgroups],
                JSON_THROW_ON_ERROR
            );
        }
        $whatifreason = null;
        if ($this->canmanage && $whatifsetting) {
            if ($this->summary->whatifreason !== null) {
                $whatifreason = get_string($this->summary->whatifreason, 'block_assessmentsummary');
            } else if ($this->hidden_in_drop_group()) {
                // The teacher's calculator shows, but students may not get one.
                $whatifreason = get_string('whatifhiddenindrop', 'block_assessmentsummary');
            }
        }

        return [
            'title' => $this->format_name($this->title()),
            'segments' => self::segments($rows),
            'showweights' => $showweights,
            'datesenabled' => $datesenabled,
            'colcount' => 1 + (int) $showweights + (int) $datesenabled + (int) $showwhatif,
            'showwhatif' => $showwhatif,
            'warning' => $this->warning($showweights),
            'whatifreason' => $whatifreason,
            'whatifjson' => $whatifjson,
        ];
    }

    /**
     * Whether a drop group holds both an item hidden from students and one they can see.
     *
     * A group wholly hidden is not offered to students at all, so it needs no warning.
     *
     * @return bool
     */
    private function hidden_in_drop_group(): bool {
        $hidden = [];
        $visible = [];
        foreach ($this->summary->rows as $row) {
            if ($row->dropgroupid === null) {
                continue;
            }
            if ($row->hiddenfromstudents) {
                $hidden[$row->dropgroupid] = true;
            } else {
                $visible[$row->dropgroupid] = true;
            }
        }
        return (bool) array_intersect_key($hidden, $visible);
    }

    /**
     * Split the rows into table body segments: each drop group (label row and items) on its own, and each run of
     * ungrouped rows on its own, so the label's scope="rowgroup" covers only its group.
     *
     * @param array $rows Exported rows in order.
     * @return array List of ['isgroup' => bool, 'rows' => array].
     */
    private static function segments(array $rows): array {
        $segments = [];
        $current = null;
        foreach ($rows as $row) {
            $key = $row['groupid'] ?? null;
            if ($current === null || $row['islabel'] || $key !== $current['key']) {
                if ($current !== null) {
                    $segments[] = ['isgroup' => $current['key'] !== null, 'rows' => $current['rows']];
                }
                $current = ['key' => $key, 'rows' => []];
            }
            $current['rows'][] = $row;
        }
        if ($current !== null) {
            $segments[] = ['isgroup' => $current['key'] !== null, 'rows' => $current['rows']];
        }
        return $segments;
    }

    /**
     * Template data for one assessment row.
     *
     * @param row $row Row.
     * @param bool $datesenabled Whether the Due column is shown.
     * @return array
     */
    private function export_row(row $row, bool $datesenabled): array {
        // Items in a drop group show no weight of their own: the group's label row carries it.
        $hasweight = $row->dropgroupid === null && !$row->extracredit && $row->weight !== null;
        $name = $this->format_name($row->name);
        $due = '';
        $duefull = '';
        if ($datesenabled) {
            if ($row->duedate === null) {
                $due = get_string('nodate', 'block_assessmentsummary');
            } else {
                // Short in the table so it fits the drawer; the full date and time show on hover.
                $due = userdate($row->duedate, get_string('strftimedue', 'block_assessmentsummary'));
                $duefull = userdate($row->duedate, get_string('strftimedaydatetime', 'langconfig'));
            }
        }
        return [
            'islabel' => false,
            'id' => $row->itemid,
            'name' => $name,
            'url' => $row->url ? $row->url->out(false) : null,
            'hiddenfromstudents' => $row->hiddenfromstudents,
            'groupid' => $row->dropgroupid,
            'ingroup' => $row->dropgroupid !== null,
            'extracredit' => $row->extracredit,
            'hasweight' => $hasweight,
            'weight' => $hasweight ? self::format_number($row->weight) : '',
            'duefull' => $duefull,
            'due' => $due,
            'hasbox' => !$row->isscale,
            // The template prints boxlabel with triple braces: it must stay built from format_string output.
            'boxlabel' => get_string('whatiflabel', 'block_assessmentsummary', $name),
        ];
    }

    /**
     * The teacher warning, if any.
     *
     * @param bool $showweights Whether weights are shown.
     * @return string|null
     */
    private function warning(bool $showweights): ?string {
        if (!$this->canmanage || !$showweights || !$this->summary->rows) {
            return null;
        }
        if ($this->summary->hasunknownweights) {
            // Blank because Moodle has not recalculated yet, or because the setup is not supported.
            $id = $this->summary->weightsstale ? 'warningstale' : 'warningunknown';
            return get_string($id, 'block_assessmentsummary');
        }
        if (abs($this->summary->weighttotal - 100) > 0.05) {
            return get_string('warningtotal', 'block_assessmentsummary', self::format_number($this->summary->weighttotal));
        }
        return null;
    }

    /**
     * The block title from the settings, or the default.
     *
     * @return string Raw title.
     */
    private function title(): string {
        $title = trim((string) ($this->config->title ?? ''));
        return $title === '' ? get_string('defaulttitle', 'block_assessmentsummary') : $title;
    }

    /**
     * A checkbox setting, on unless turned off.
     *
     * @param string $name Setting name.
     * @return bool
     */
    private function setting(string $name): bool {
        return !isset($this->config->$name) || !empty($this->config->$name);
    }

    /**
     * Format a name for output (filters such as multilang applied, markup stripped).
     *
     * @param string $name Raw name.
     * @return string HTML-safe text.
     */
    private function format_name(string $name): string {
        return format_string($name, true, ['context' => $this->context]);
    }
}
