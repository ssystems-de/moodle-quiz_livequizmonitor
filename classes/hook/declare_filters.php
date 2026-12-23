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
 * Hook to declare filters for the filter toolbar of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use cm_info;
use context;
use context_module;
use context_system;
use core\output\pix_icon;
use quiz_livequizmonitor\local\extension_id;
use stdClass;

/**
 * Lets plugins declare filters for the filter toolbar of the live quiz monitor.
 *
 * A filter has options, e.g. the filter "Battery" with the options "Low" and "OK". Each filter is
 * its own group in the toolbar, with "All" first; users can select one option per filter, and
 * filters combine with AND. Which students match an option is set in the extend_rows hook with
 * add_filter_match(), together with columns and highlights.
 *
 * Dispatched with a quiz once per monitor state build (page load and every poll), right before
 * extend_rows: declare the filters that make sense for this quiz, without loading per-student data.
 * Without a quiz (e.g. for a site setting), declare every filter your plugin can offer.
 *
 * - Pass the component of your plugin and the names of the filter and the option separately;
 *   names may only contain letters and digits. The filter id is "<component>-<filter>".
 * - Filters and options are shown in declaration order. A filter without options is not shown.
 *   New filters and options appear after a page reload; counts and matches update on every poll.
 * - Programming errors throw a coding_exception: an invalid component or name, a duplicate filter
 *   or option, an option for a filter that is not declared.
 * - Labels may come from data. An empty label shows the name instead, with a developer debugging
 *   message.
 *
 * Columns are declared with the declare_columns hook.
 */
#[\core\attribute\label('Declare filters for the filter toolbar of the live quiz monitor.')]
#[\core\attribute\tags('quiz_livequizmonitor')]
final class declare_filters {
    /** @var stdClass|null Course record, null without a quiz. */
    protected $course;

    /** @var cm_info|null Quiz course module, null without a quiz. */
    protected $cm;

    /** @var stdClass|null Quiz record, null without a quiz. */
    protected $quiz;

    /** @var array[] Declared filters indexed by id, in declaration order, with their options indexed by name. */
    protected $filters = [];

    /**
     * Constructor.
     *
     * @param stdClass|null $course Course record, null without a quiz.
     * @param cm_info|null $cm Quiz course module, null without a quiz.
     * @param stdClass|null $quiz Quiz record, null without a quiz.
     * @throws \coding_exception If only some of course, course module and quiz are given.
     */
    public function __construct(?stdClass $course = null, ?cm_info $cm = null, ?stdClass $quiz = null) {
        if (($course === null) !== ($cm === null) || ($cm === null) !== ($quiz === null)) {
            throw new \coding_exception('Pass course, course module and quiz together, or none of them');
        }
        $this->course = $course;
        $this->cm = $cm;
        $this->quiz = $quiz;
    }

    // Monitor data.

    /**
     * Course of the monitored quiz.
     *
     * @return stdClass|null Null without a quiz, e.g. for a site setting.
     */
    public function get_course(): ?stdClass {
        return $this->course;
    }

    /**
     * Course module of the monitored quiz.
     *
     * @return cm_info|null Null without a quiz, e.g. for a site setting.
     */
    public function get_cm(): ?cm_info {
        return $this->cm;
    }

    /**
     * Record of the monitored quiz.
     *
     * @return stdClass|null Null without a quiz, e.g. for a site setting.
     */
    public function get_quiz(): ?stdClass {
        return $this->quiz;
    }

    /**
     * Module context of the monitored quiz, or the system context without a quiz.
     *
     * @return context
     */
    public function get_context(): context {
        return $this->cm ? context_module::instance($this->cm->id) : context_system::instance();
    }

    // Filters.

    /**
     * Declare a filter, shown as its own group in the toolbar.
     *
     * @param string $component Component of your plugin, e.g. "local_sebstatus".
     * @param string $filter Name of the filter, letters and digits only, e.g. "battery".
     * @param string $label Filter label, already localised. If empty, the name is shown.
     * @throws \coding_exception If the component or the name is invalid, or the filter is already declared.
     */
    public function add_filter(string $component, string $filter, string $label): void {
        $id = extension_id::make($component, $filter, 'filter');
        if (isset($this->filters[$id])) {
            throw new \coding_exception("Live quiz monitor filter '{$id}' is already declared");
        }

        $this->filters[$id] = [
            'id' => $id,
            'label' => self::label_or_name($label, $filter, "Live quiz monitor filter '{$id}'"),
            'options' => [],
        ];
    }

    /**
     * Declare an option of a filter.
     *
     * @param string $component Component of your plugin, as passed to add_filter().
     * @param string $filter Name of the filter, as passed to add_filter().
     * @param string $option Name of the option, letters and digits only, e.g. "low".
     * @param string $label Option label, already localised. If empty, the name is shown.
     * @param pix_icon|null $icon Optional icon shown before the label.
     * @throws \coding_exception If a name is invalid, the filter is not declared or the option is already declared.
     */
    public function add_filter_option(
        string $component,
        string $filter,
        string $option,
        string $label,
        ?pix_icon $icon = null,
    ): void {
        $id = extension_id::make($component, $filter, 'filter');
        extension_id::check_name($option, 'filter option');
        if (!isset($this->filters[$id])) {
            throw new \coding_exception("Live quiz monitor filter '{$id}' is not declared, declare it before its options");
        }
        if (isset($this->filters[$id]['options'][$option])) {
            throw new \coding_exception("Live quiz monitor filter '{$id}' already has an option '{$option}'");
        }

        $this->filters[$id]['options'][$option] = [
            'id' => $option,
            'label' => self::label_or_name($label, $option, "Live quiz monitor filter option '{$id}' '{$option}'"),
            'iconkey' => $icon ? (string) $icon->pix : '',
            'iconcomponent' => $icon ? (string) $icon->component : '',
        ];
    }

    // Results, read by the monitor and by extend_rows.

    /**
     * Whether a filter is declared.
     *
     * @param string $component Component of the plugin.
     * @param string $filter Name of the filter.
     * @return bool
     */
    public function has_filter(string $component, string $filter): bool {
        return isset($this->filters[$component . '-' . $filter]);
    }

    /**
     * Whether an option of a filter is declared.
     *
     * @param string $component Component of the plugin.
     * @param string $filter Name of the filter.
     * @param string $option Name of the option.
     * @return bool
     */
    public function has_option(string $component, string $filter, string $option): bool {
        return isset($this->filters[$component . '-' . $filter]['options'][$option]);
    }

    /**
     * Declared filters with their options, in declaration order. Filters without options are left out.
     *
     * @return array[] List of ['id', 'label', 'options' => list of ['id', 'label', 'iconkey', 'iconcomponent']].
     */
    public function get_filters(): array {
        $result = [];
        foreach ($this->filters as $filter) {
            if ($filter['options']) {
                $result[] = ['id' => $filter['id'], 'label' => $filter['label'], 'options' => array_values($filter['options'])];
            }
        }
        return $result;
    }

    /**
     * The label, or the name if the label is empty.
     *
     * @param string $label Label, already localised.
     * @param string $name Name to show instead of an empty label.
     * @param string $what What the label is for, used in the debugging message.
     * @return string
     */
    protected static function label_or_name(string $label, string $name, string $what): string {
        if (trim($label) !== '') {
            return $label;
        }
        // The label may come from data, so this does not break the monitor.
        debugging("{$what} has no label, its name is shown instead", DEBUG_DEVELOPER);
        return $name;
    }
}
