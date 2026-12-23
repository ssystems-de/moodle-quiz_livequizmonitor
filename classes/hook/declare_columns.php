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
 * Hook to declare columns for the table of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use cm_info;
use context;
use context_module;
use context_system;
use quiz_livequizmonitor\local\extension_id;
use stdClass;

/**
 * Lets plugins declare columns for the table of the live quiz monitor.
 *
 * The site admin chooses which of the declared columns the monitor shows. The values are set
 * in the extend_rows hook with set_value() or set_html_value().
 *
 * Dispatched with a quiz once per monitor state build (page load and every poll), before
 * extend_rows: declare the columns that make sense for this quiz, without loading per-student data.
 * Dispatched without a quiz for the site setting: declare every column your plugin can offer.
 *
 * - Pass the component of your plugin and the name of the column separately; names may only
 *   contain letters and digits. The column id is "<component>-<name>".
 * - Columns are shown in declaration order, after the built-in data columns and before the actions
 *   column. New columns appear after a page reload; values update on every poll.
 * - Programming errors throw a coding_exception: an invalid component or name, a duplicate column.
 * - Labels may come from data. An empty label shows the name instead, with a developer debugging
 *   message.
 */
#[\core\attribute\label('Declare columns for the table of the live quiz monitor.')]
#[\core\attribute\tags('quiz_livequizmonitor')]
final class declare_columns {
    /** @var stdClass|null Course record, null without a quiz. */
    protected $course;

    /** @var cm_info|null Quiz course module, null without a quiz. */
    protected $cm;

    /** @var stdClass|null Quiz record, null without a quiz. */
    protected $quiz;

    /** @var array[] Declared columns indexed by id, in declaration order. */
    protected $columns = [];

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
     * @return stdClass|null Null without a quiz, for the site setting.
     */
    public function get_course(): ?stdClass {
        return $this->course;
    }

    /**
     * Course module of the monitored quiz.
     *
     * @return cm_info|null Null without a quiz, for the site setting.
     */
    public function get_cm(): ?cm_info {
        return $this->cm;
    }

    /**
     * Record of the monitored quiz.
     *
     * @return stdClass|null Null without a quiz, for the site setting.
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

    // Columns.

    /**
     * Declare a column.
     *
     * @param string $component Component of your plugin, e.g. "local_sebstatus".
     * @param string $column Name of the column, letters and digits only, e.g. "battery".
     * @param string $label Column header, already localised. If empty, the name is shown.
     * @param bool $defaulthidden Whether the column is hidden until the user shows it.
     * @throws \coding_exception If the component or the name is invalid, or the column is already declared.
     */
    public function add_column(string $component, string $column, string $label, bool $defaulthidden = false): void {
        $id = extension_id::make($component, $column, 'column');
        if (isset($this->columns[$id])) {
            throw new \coding_exception("Live quiz monitor column '{$id}' is already declared");
        }
        if (trim($label) === '') {
            // The label may come from data, so this does not break the monitor.
            debugging("Live quiz monitor column '{$id}' has no label, its name is shown instead", DEBUG_DEVELOPER);
            $label = $column;
        }

        $this->columns[$id] = [
            'id' => $id,
            'label' => $label,
            'defaulthidden' => $defaulthidden,
        ];
    }

    // Results, read by the monitor, the site setting and extend_rows.

    /**
     * Whether a column is declared.
     *
     * This doesn't tell whether the site admin chose to show it, see extend_rows::is_column_enabled().
     *
     * @param string $component Component of the plugin.
     * @param string $column Name of the column.
     * @return bool
     */
    public function has_column(string $component, string $column): bool {
        return isset($this->columns[$component . '-' . $column]);
    }

    /**
     * Declared columns, in declaration order.
     *
     * @return array[] List of ['id' => string, 'label' => string, 'defaulthidden' => bool].
     */
    public function get_columns(): array {
        return array_values($this->columns);
    }
}
