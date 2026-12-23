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
 * Configurable extension hook callbacks for PHPUnit tests.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\tests;

use core\output\pix_icon;
use moodle_url;
use quiz_livequizmonitor\hook\before_monitor_page_render;
use quiz_livequizmonitor\hook\declare_columns;
use quiz_livequizmonitor\hook\declare_filters;
use quiz_livequizmonitor\hook\extend_rows;

/**
 * Callbacks whose behaviour each test sets per component in self::$config.
 *
 * Each test component registers the callbacks of its own class (see extension_callbacks_second),
 * so the callbacks know which configuration to use.
 *
 * Config per component:
 * - columns: list of [component, column, label, defaulthidden] (declare_columns)
 * - columnquizids: column name => ids of the only quizzes that the column is declared for;
 *   columns that are not listed here are declared for every quiz
 * - values: list of [component, column, userid, value, sortvalue, ishtml]
 * - highlights: list of [userid, severity]
 * - actions: list of [userid, label, url path, withicon, newtab]
 * - filters: list of [component, filter, label] (declare_filters)
 * - options: list of [component, filter, option, label, withicon] (declare_filters)
 * - matches: list of [component, filter, option, userid]
 * - throw: true to throw after the contributions were made
 */
class extension_callbacks {
    /** @var string Component whose configuration the callbacks of this class use. */
    public const COMPONENT = 'quiz_livequizmonitor';

    /** @var array[] Behaviour per component. */
    public static $config = [];

    /** @var array[] Recorded calls per hook class: list of ['component', 'userids'] (declare_*: ['component', 'quizid']). */
    public static $calls = [];

    /** @var callable|null Callback run by the page hook. */
    public static $pagecallback = null;

    /**
     * Reset configuration and recorded calls.
     */
    public static function reset(): void {
        self::$config = [];
        self::$calls = [];
        self::$pagecallback = null;
    }

    /**
     * Declaration callback: declare the configured columns.
     *
     * Like a real plugin, it declares only the columns that the quiz uses, or all of them
     * without a quiz (for the site setting).
     *
     * @param declare_columns $hook Hook.
     */
    public static function declare_columns(declare_columns $hook): void {
        // Without a quiz, the quiz id is 0.
        $quizid = (int) ($hook->get_quiz()->id ?? 0);

        // Record the call, so that tests can check how often the hook ran, and for which quiz.
        self::$calls[declare_columns::class][] = ['component' => static::COMPONENT, 'quizid' => $quizid];

        // The columns that the test configured for this component, if any.
        $config = self::$config[static::COMPONENT] ?? [];
        foreach ($config['columns'] ?? [] as [$component, $column, $label, $defaulthidden]) {
            // Skip a column that is limited to other quizzes.
            $onlyquizids = $config['columnquizids'][$column] ?? null;
            if ($quizid && $onlyquizids !== null && !in_array($quizid, $onlyquizids, true)) {
                continue;
            }
            $hook->add_column($component, $column, $label, $defaulthidden);
        }
    }

    /**
     * Declaration callback: declare the configured filter groups and filters.
     *
     * @param declare_filters $hook Hook.
     */
    public static function declare_filters(declare_filters $hook): void {
        self::$calls[declare_filters::class][] = [
            'component' => static::COMPONENT,
            'quizid' => (int) ($hook->get_quiz()->id ?? 0),
        ];
        $config = self::$config[static::COMPONENT] ?? [];

        foreach ($config['filters'] ?? [] as [$component, $filter, $label]) {
            $hook->add_filter($component, $filter, $label);
        }
        foreach ($config['options'] ?? [] as [$component, $filter, $option, $label, $withicon]) {
            $hook->add_filter_option($component, $filter, $option, $label, $withicon ? new pix_icon('i/warning', '') : null);
        }
    }

    /**
     * Row callback: add the configured values, highlights, actions and filter matches.
     *
     * @param extend_rows $hook Hook.
     */
    public static function extend_rows(extend_rows $hook): void {
        self::$calls[extend_rows::class][] = [
            'component' => static::COMPONENT,
            'userids' => $hook->get_userids(),
        ];
        $config = self::$config[static::COMPONENT] ?? [];

        foreach ($config['values'] ?? [] as [$component, $column, $userid, $value, $sortvalue, $ishtml]) {
            // A plugin that declares a column for some quizzes only must check it before setting values.
            if (isset($config['columnquizids'][$column]) && !$hook->is_column_enabled($component, $column)) {
                continue;
            }
            if ($ishtml) {
                $hook->set_html_value($component, $column, $userid, $value, $sortvalue);
            } else {
                $hook->set_value($component, $column, $userid, $value, $sortvalue);
            }
        }
        foreach ($config['highlights'] ?? [] as [$userid, $severity]) {
            $hook->set_highlight($userid, $severity);
        }
        foreach ($config['actions'] ?? [] as [$userid, $label, $path, $withicon, $newtab]) {
            $icon = $withicon ? new pix_icon('i/info', '') : null;
            $hook->add_action($userid, $label, new moodle_url($path, ['id' => $userid]), $icon, $newtab);
        }
        foreach ($config['matches'] ?? [] as [$component, $filter, $option, $userid]) {
            $hook->add_filter_match($component, $filter, $option, $userid);
        }

        if (!empty($config['throw'])) {
            throw new \coding_exception('Fixture failure in extend_rows');
        }
    }

    /**
     * Page callback.
     *
     * @param before_monitor_page_render $hook Hook.
     */
    public static function before_monitor_page_render(before_monitor_page_render $hook): void {
        self::$calls[before_monitor_page_render::class][] = ['component' => '', 'userids' => []];
        if (self::$pagecallback) {
            call_user_func(self::$pagecallback, $hook);
        }
    }
}
