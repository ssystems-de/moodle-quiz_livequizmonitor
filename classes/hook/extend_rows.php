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
 * Hook to add column values, row highlights and row actions to the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use cm_info;
use context_module;
use core\output\pix_icon;
use core_text;
use moodle_url;
use quiz_livequizmonitor\local\extension_id;
use stdClass;

/**
 * Lets plugins add column values, row highlights and row actions to the live quiz monitor.
 *
 * Dispatched once per monitor state build (page load and every poll) with all students the
 * current user may see, so callbacks can load their data in one batch and use it for columns,
 * highlights and actions alike.
 *
 * - Columns are declared with the declare_columns hook; here callbacks set their values. Values
 *   for a column that the site admin switched off are ignored silently; check is_column_enabled()
 *   to avoid loading data for it.
 * - If several plugins highlight the same row, the highest severity wins (danger > warning > info).
 * - Actions are plain links, shown after the built-in entries of the actions menu, separated by a divider.
 * - Programming errors that do not depend on data (invalid component or name, value
 *   for a column that is not declared, unknown severity, match for a filter that is not declared)
 *   throw a coding_exception.
 * - Labels may come from data. An action with an empty label is left out, with a developer debugging
 *   message. Users who are not shown in the monitor are ignored silently.
 * - Filters and their options are declared with the declare_filters hook; here callbacks mark which
 *   students match an option. Check has_filter() first: filters may be declared for some quizzes
 *   only. A match for an option that is not declared is ignored with a debugging message, because
 *   options often come from data.
 */
#[\core\attribute\label('Add column values, row highlights and row actions to the live quiz monitor.')]
#[\core\attribute\tags('quiz_livequizmonitor')]
final class extend_rows {
    /** @var string Informational highlight. */
    public const SEVERITY_INFO = 'info';

    /** @var string Warning highlight. */
    public const SEVERITY_WARNING = 'warning';

    /** @var string Danger highlight. */
    public const SEVERITY_DANGER = 'danger';

    /** @var int[] Rank of each severity, higher wins. */
    protected const SEVERITY_RANKS = [
        self::SEVERITY_INFO => 1,
        self::SEVERITY_WARNING => 2,
        self::SEVERITY_DANGER => 3,
    ];

    /** @var string[] Row fields handed out by get_student_rows(). */
    protected const STUDENT_ROW_FIELDS = [
        'userid',
        'fullname',
        'email',
        'status',
        'attemptid',
        'attemptendat',
        'endtime',
        'timeremaining',
        'progressanswered',
        'progresstotal',
    ];

    /** @var stdClass Course record. */
    protected $course;

    /** @var cm_info Quiz course module. */
    protected $cm;

    /** @var stdClass Quiz record. */
    protected $quiz;

    /** @var int Active group id (0 = all groups). */
    protected $groupid;

    /** @var stdClass[] Monitor rows indexed by user id. Internal, never handed out. */
    protected $rows = [];

    /** @var declare_columns|null Columns declared for this quiz, null when none were declared. */
    protected $columns;

    /** @var string[] Ids of the columns that the site admin switched off. */
    protected $disabledcolumns;

    /** @var array[] Cells indexed by user id and column id. */
    protected $cells = [];

    /** @var string[] Highest severity per student, indexed by user id. */
    protected $highlights = [];

    /** @var array[] Actions per student, indexed by user id, in the order they were added. */
    protected $actions = [];

    /** @var declare_filters|null Filters declared for this quiz, null when none were declared. */
    protected $filters;

    /** @var array[] Matched options per student and filter, indexed by user id, filter id and option name. */
    protected $filtermatches = [];

    /**
     * Constructor.
     *
     * @param stdClass $course Course record.
     * @param cm_info $cm Quiz course module.
     * @param stdClass $quiz Quiz record.
     * @param int $groupid Active group id (0 = all groups).
     * @param stdClass[] $rows Student rows of the monitor.
     * @param declare_filters|null $filters Filters declared for this quiz, after the declare_filters dispatch.
     * @param declare_columns|null $columns Columns declared for this quiz, after the declare_columns dispatch.
     * @param string[] $disabledcolumns Ids of the columns that the site admin switched off.
     */
    public function __construct(
        stdClass $course,
        cm_info $cm,
        stdClass $quiz,
        int $groupid,
        array $rows,
        ?declare_filters $filters = null,
        ?declare_columns $columns = null,
        array $disabledcolumns = [],
    ) {
        $this->course = $course;
        $this->cm = $cm;
        $this->quiz = $quiz;
        $this->groupid = $groupid;
        foreach ($rows as $row) {
            $this->rows[(int) $row->userid] = $row;
        }
        $this->filters = $filters;
        $this->columns = $columns;
        $this->disabledcolumns = $disabledcolumns;
    }

    // Monitor data.

    /**
     * Course of the monitored quiz.
     *
     * @return stdClass
     */
    public function get_course(): stdClass {
        return $this->course;
    }

    /**
     * Course module of the monitored quiz.
     *
     * @return cm_info
     */
    public function get_cm(): cm_info {
        return $this->cm;
    }

    /**
     * Record of the monitored quiz.
     *
     * @return stdClass
     */
    public function get_quiz(): stdClass {
        return $this->quiz;
    }

    /**
     * Module context of the monitored quiz.
     *
     * @return context_module
     */
    public function get_context(): context_module {
        return context_module::instance($this->cm->id);
    }

    /**
     * Active group of the monitor (0 = all groups).
     *
     * @return int
     */
    public function get_groupid(): int {
        return $this->groupid;
    }

    /**
     * Data of the student rows shown in the monitor for the current user, indexed by user id.
     *
     * These are not user records, but new objects with these fields of the monitor rows:
     * userid, fullname, email ('' if the user may not see it), status, attemptid, attemptendat, endtime,
     * timeremaining, progressanswered, progresstotal.
     * Note, override and blocked flags are set after the hook and are not available.
     *
     * @return stdClass[]
     */
    public function get_student_rows(): array {
        // Built on each call, so one callback cannot change what the next one sees.
        $result = [];
        foreach ($this->rows as $userid => $row) {
            $studentrow = new stdClass();
            foreach (self::STUDENT_ROW_FIELDS as $field) {
                $studentrow->{$field} = $row->{$field} ?? null;
            }
            $result[$userid] = $studentrow;
        }
        return $result;
    }

    /**
     * User ids of the students shown in the monitor.
     *
     * @return int[]
     */
    public function get_userids(): array {
        return array_keys($this->rows);
    }

    // Columns.

    /**
     * Whether a column is declared for this quiz with the declare_columns hook, and the site admin
     * has chosen to show it.
     *
     * Values for a column that is switched off are ignored, so you only need this to avoid loading
     * data that isn't shown.
     *
     * @param string $component Component of the plugin, as passed to declare_columns::add_column().
     * @param string $column Name of the column, as passed to declare_columns::add_column().
     * @return bool
     */
    public function is_column_enabled(string $component, string $column): bool {
        return $this->columns !== null
            && $this->columns->has_column($component, $column)
            && !in_array($component . '-' . $column, $this->disabledcolumns, true);
    }

    /**
     * Set a plain text value. The text is escaped.
     *
     * @param string $component Component of your plugin, as passed to declare_columns::add_column().
     * @param string $column Name of the column, as passed to declare_columns::add_column().
     * @param int $userid Student user id.
     * @param string $text Plain text.
     * @param int|float|string|null $sortvalue Value to sort by; null sorts by the text.
     * @throws \coding_exception If the column is not declared for this quiz.
     */
    public function set_value(
        string $component,
        string $column,
        int $userid,
        string $text,
        int|float|string|null $sortvalue = null,
    ): void {
        $id = $this->get_shown_column_id($component, $column, $userid);
        if ($id !== null) {
            $this->add_cell($id, $userid, s($text), $sortvalue);
        }
    }

    /**
     * Set an HTML value. The markup is cleaned, unsafe content (scripts, event handlers) is removed.
     *
     * @param string $component Component of your plugin, as passed to declare_columns::add_column().
     * @param string $column Name of the column, as passed to declare_columns::add_column().
     * @param int $userid Student user id.
     * @param string $html HTML fragment.
     * @param int|float|string|null $sortvalue Value to sort by; null sorts by the plain text of the HTML.
     * @throws \coding_exception If the column is not declared for this quiz.
     */
    public function set_html_value(
        string $component,
        string $column,
        int $userid,
        string $html,
        int|float|string|null $sortvalue = null,
    ): void {
        $id = $this->get_shown_column_id($component, $column, $userid);
        if ($id !== null) {
            $display = format_text($html, FORMAT_HTML, ['context' => $this->get_context(), 'filter' => false]);
            $this->add_cell($id, $userid, $display, $sortvalue);
        }
    }

    // Highlights.

    /**
     * Highlight a student's row.
     *
     * @param int $userid Student user id.
     * @param string $severity One of the SEVERITY_* constants.
     * @throws \coding_exception If the severity is unknown.
     */
    public function set_highlight(int $userid, string $severity): void {
        if (!isset(self::SEVERITY_RANKS[$severity])) {
            throw new \coding_exception("Unknown live quiz monitor row severity '{$severity}'");
        }
        if (!$this->is_known_user($userid)) {
            return;
        }

        $current = $this->highlights[$userid] ?? null;
        if ($current === null || self::SEVERITY_RANKS[$severity] > self::SEVERITY_RANKS[$current]) {
            $this->highlights[$userid] = $severity;
        }
    }

    // Actions.

    /**
     * Add a link to a student's actions menu.
     *
     * @param int $userid Student user id.
     * @param string $label Link text, already localised.
     * @param moodle_url $url Link target.
     * @param pix_icon|null $icon Optional icon shown before the label.
     * @param bool $newtab Whether the link opens in a new browser tab.
     */
    public function add_action(
        int $userid,
        string $label,
        moodle_url $url,
        ?pix_icon $icon = null,
        bool $newtab = false,
    ): void {
        if (trim($label) === '') {
            // The label may come from data, so this does not break the monitor.
            debugging('Live quiz monitor row action has no label and is not shown', DEBUG_DEVELOPER);
            return;
        }
        if (!$this->is_known_user($userid)) {
            return;
        }

        $this->actions[$userid][] = [
            'label' => $label,
            'url' => $url->out(false),
            'iconkey' => $icon ? (string) $icon->pix : '',
            'iconcomponent' => $icon ? (string) $icon->component : '',
            'newtab' => $newtab,
        ];
    }

    // Filters.

    /**
     * Whether a filter is declared for this quiz with the declare_filters hook.
     *
     * Check this before marking matches: a plugin may declare its filters for some quizzes only.
     *
     * @param string $component Component of the plugin, as passed to declare_filters::add_filter().
     * @param string $filter Name of the filter, as passed to declare_filters::add_filter().
     * @return bool
     */
    public function has_filter(string $component, string $filter): bool {
        return $this->filters !== null && $this->filters->has_filter($component, $filter);
    }

    /**
     * Mark a student as matching an option of a declared filter.
     *
     * @param string $component Component of the plugin, as passed to declare_filters::add_filter().
     * @param string $filter Name of the filter, as passed to declare_filters::add_filter().
     * @param string $option Name of the option, as passed to declare_filters::add_filter_option().
     * @param int $userid Student user id.
     * @throws \coding_exception If the filter is not declared for this quiz.
     */
    public function add_filter_match(string $component, string $filter, string $option, int $userid): void {
        $id = extension_id::make($component, $filter, 'filter');
        if (!$this->has_filter($component, $filter)) {
            throw new \coding_exception("Live quiz monitor filter '{$id}' is not declared");
        }
        if (!$this->is_known_user($userid)) {
            return;
        }
        if (!$this->filters->has_option($component, $filter, $option)) {
            // Options often come from data (e.g. rooms), so this does not break the monitor.
            debugging("Live quiz monitor filter '{$id}' has no option '{$option}', the match is ignored", DEBUG_DEVELOPER);
            return;
        }

        // Keys make a second match for the same option a no-op.
        $this->filtermatches[$userid][$id][$option] = true;
    }

    // Results, read by the monitor after the dispatch.

    /**
     * Extension cell values per student.
     *
     * @return array[] User id => column id => ['column', 'display', 'sortvalue', 'sortnumeric'].
     */
    public function get_extension_cells(): array {
        return $this->cells;
    }

    /**
     * Highest severity per student over all callbacks.
     *
     * @return string[] User id => severity.
     */
    public function get_highlights(): array {
        return $this->highlights;
    }

    /**
     * Actions per student, in the order they were added.
     *
     * @return array[] User id => list of ['label', 'url', 'iconkey', 'iconcomponent', 'newtab'].
     */
    public function get_actions(): array {
        return $this->actions;
    }

    /**
     * Matched options per student, filters and options in declaration order.
     *
     * @return array[] User id => list of ['filter' => filter id, 'options' => list of option names].
     */
    public function get_filter_matches(): array {
        $filters = $this->filters ? $this->filters->get_filters() : [];
        $result = [];
        foreach ($this->filtermatches as $userid => $matches) {
            $result[$userid] = [];
            foreach ($filters as $filter) {
                $options = array_values(array_filter(
                    array_column($filter['options'], 'id'),
                    static fn(string $option): bool => isset($matches[$filter['id']][$option])
                ));
                if ($options) {
                    $result[$userid][] = ['filter' => $filter['id'], 'options' => $options];
                }
            }
        }
        return $result;
    }

    // Internal helpers.

    /**
     * Get the id of the column to set a value in, or null if the value isn't shown.
     *
     * @param string $component Component of the plugin.
     * @param string $column Name of the column.
     * @param int $userid Student user id.
     * @return string|null Null if the column is switched off, or the user isn't shown in the monitor.
     * @throws \coding_exception If the column is not declared for this quiz.
     */
    protected function get_shown_column_id(string $component, string $column, int $userid): ?string {
        $id = extension_id::make($component, $column, 'column');
        if ($this->columns === null || !$this->columns->has_column($component, $column)) {
            throw new \coding_exception("Live quiz monitor column '{$id}' is not declared");
        }
        return $this->is_column_enabled($component, $column) && $this->is_known_user($userid) ? $id : null;
    }

    /**
     * Store a cleaned cell value.
     *
     * @param string $id Column id, from get_shown_column_id().
     * @param int $userid Student user id.
     * @param string $display Safe HTML to render.
     * @param int|float|string|null $sortvalue Value to sort by.
     */
    protected function add_cell(string $id, int $userid, string $display, int|float|string|null $sortvalue): void {
        if ($sortvalue === null) {
            // Without an explicit sort value, sort by the visible text.
            $sortvalue = core_text::strtolower(trim(html_entity_decode(strip_tags($display), ENT_QUOTES, 'UTF-8')));
        }

        $this->cells[$userid][$id] = [
            'column' => $id,
            'display' => $display,
            'sortvalue' => (string) $sortvalue,
            'sortnumeric' => is_int($sortvalue) || is_float($sortvalue),
        ];
    }

    /**
     * Whether the user id belongs to a student shown in the monitor.
     *
     * Other users are ignored silently: callbacks may pass all users they have data for,
     * even if some of them are not shown (e.g. because of the active group).
     *
     * @param int $userid User id.
     * @return bool
     */
    protected function is_known_user(int $userid): bool {
        return isset($this->rows[$userid]);
    }
}
