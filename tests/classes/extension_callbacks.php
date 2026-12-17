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
use quiz_livequizmonitor\hook\declare_filters;
use quiz_livequizmonitor\hook\declare_page_actions;
use quiz_livequizmonitor\hook\extend_rows;

/**
 * Callbacks whose behaviour each test sets per component in self::$config.
 *
 * Each test component registers the callbacks of its own class (see extension_callbacks_second),
 * so the callbacks know which configuration to use.
 *
 * Config per component:
 * - columns: list of [component, column, label, defaulthidden]
 * - values: list of [component, column, userid, value, sortvalue, ishtml]
 * - highlights: list of [userid, severity]
 * - actions: list of [userid, label, url path, withicon, newtab]
 * - filters: list of [component, filter, label] (declare_filters)
 * - options: list of [component, filter, option, label, withicon] (declare_filters)
 * - matches: list of [component, filter, option, userid]
 * - pageactions: list of [component, name, label, url path, withicon, newtab (optional)] (declare_page_actions)
 * - pageactionscapability: capability the user needs for the page actions, like in a real plugin
 * - throw: true to throw in extend_rows after the contributions were made
 */
class extension_callbacks {
    /** @var string Component whose configuration the callbacks of this class use. */
    public const COMPONENT = 'quiz_livequizmonitor';

    /** @var array[] Behaviour per component. */
    public static $config = [];

    /**
     * @var array[] Recorded calls per hook class: list of ['component', 'userids'] (declare_filters: ['component', 'quizid'],
     * declare_page_actions: ['component', 'groupid']).
     */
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
     * Row callback: add the configured columns, values, highlights, actions and filter matches.
     *
     * @param extend_rows $hook Hook.
     */
    public static function extend_rows(extend_rows $hook): void {
        self::$calls[extend_rows::class][] = [
            'component' => static::COMPONENT,
            'userids' => $hook->get_userids(),
        ];
        $config = self::$config[static::COMPONENT] ?? [];

        foreach ($config['columns'] ?? [] as [$component, $column, $label, $defaulthidden]) {
            $hook->add_column($component, $column, $label, $defaulthidden);
        }
        foreach ($config['values'] ?? [] as [$component, $column, $userid, $value, $sortvalue, $ishtml]) {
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
     * Page action callback: declare the configured actions, with the course module and the group in the URL.
     *
     * @param declare_page_actions $hook Hook.
     */
    public static function declare_page_actions(declare_page_actions $hook): void {
        self::$calls[declare_page_actions::class][] = [
            'component' => static::COMPONENT,
            'groupid' => $hook->get_groupid(),
        ];
        $config = self::$config[static::COMPONENT] ?? [];

        $capability = $config['pageactionscapability'] ?? '';
        if ($capability !== '' && !has_capability($capability, $hook->get_context())) {
            return;
        }
        $params = ['cmid' => $hook->get_cm()->id, 'groupid' => $hook->get_groupid()];
        foreach ($config['pageactions'] ?? [] as $action) {
            [$component, $name, $label, $path, $withicon] = $action;
            $icon = $withicon ? new pix_icon('i/info', '') : null;
            $hook->add_action($component, $name, $label, new moodle_url($path, $params), $icon, $action[5] ?? false);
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
