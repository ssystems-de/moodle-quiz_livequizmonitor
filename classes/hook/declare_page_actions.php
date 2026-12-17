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
 * Hook to declare actions for all students in the header of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use cm_info;
use context_module;
use core\output\pix_icon;
use moodle_url;
use quiz_livequizmonitor\local\extension_id;
use quiz_livequizmonitor\output\monitor_report;
use stdClass;

/**
 * Lets plugins add actions for all students to the header of the live quiz monitor.
 *
 * A page action applies to all students of the active group, like "Extend time" in the header. It
 * is shown as a button next to it. Actions for a single student are row actions: add them with
 * add_action() in the extend_rows hook.
 *
 * Dispatched once per page load, never on a poll. It is not dispatched when the monitor is not
 * shown, e.g. when the user is not in any group.
 *
 * - The button is a plain link to your URL. To handle the click in your own JavaScript, load it in
 *   the before_monitor_page_render hook and find the button by its data-page-action attribute. The
 *   value is the action id "<component>-<name>".
 * - The monitor only shows the button, it does not protect your action. Your page or web service
 *   has to check the login, capabilities, the group and which students the user may see. Opening
 *   the URL must not change anything; changes need a form or a confirmation, and the sesskey.
 * - Programming errors throw a coding_exception: an invalid component or name, a duplicate action.
 * - Labels may come from data. An empty label shows the name instead, with a developer debugging
 *   message.
 */
#[\core\attribute\label('Declare actions for all students in the header of the live quiz monitor.')]
#[\core\attribute\tags('quiz_livequizmonitor')]
final class declare_page_actions {
    /** @var monitor_report The monitor page the actions are shown on. */
    protected $report;

    /** @var array[] Declared actions indexed by id, in declaration order. */
    protected $actions = [];

    /**
     * Constructor.
     *
     * @param monitor_report $report The monitor page the actions are shown on.
     */
    public function __construct(monitor_report $report) {
        $this->report = $report;
    }

    // Monitor data.

    /**
     * Course of the monitored quiz.
     *
     * @return stdClass
     */
    public function get_course(): stdClass {
        return $this->report->get_course();
    }

    /**
     * Course module of the monitored quiz.
     *
     * @return cm_info
     */
    public function get_cm(): cm_info {
        return $this->report->get_cm();
    }

    /**
     * Record of the monitored quiz.
     *
     * @return stdClass
     */
    public function get_quiz(): stdClass {
        return $this->report->get_quiz();
    }

    /**
     * Module context of the monitored quiz, e.g. to check your own capabilities.
     *
     * @return context_module
     */
    public function get_context(): context_module {
        return context_module::instance($this->get_cm()->id);
    }

    /**
     * Active group of the monitor, already checked for the current user.
     *
     * @return int Group id. 0 means all students the user may see, not "no restriction".
     */
    public function get_groupid(): int {
        return $this->report->get_groupid();
    }

    // Page actions.

    /**
     * Add an action for all students of the active group, shown as a button in the header.
     *
     * @param string $component Component of your plugin, e.g. "local_sebstatus".
     * @param string $name Name of the action, letters and digits only, e.g. "messageall".
     * @param string $label Button text, already localised. If empty, the name is shown.
     * @param moodle_url $url Page that handles the action, e.g. with a form or a confirmation.
     * @param pix_icon|null $icon Optional icon shown before the label.
     * @param bool $newtab Whether the link opens in a new browser tab. Use it if the URL returns a file.
     * @throws \coding_exception If the component or the name is invalid, or the action is already declared.
     */
    public function add_action(
        string $component,
        string $name,
        string $label,
        moodle_url $url,
        ?pix_icon $icon = null,
        bool $newtab = false,
    ): void {
        $id = extension_id::make($component, $name, 'page action');
        if (isset($this->actions[$id])) {
            throw new \coding_exception("Live quiz monitor page action '{$id}' is already declared");
        }

        $this->actions[$id] = [
            'id' => $id,
            'label' => extension_id::label_or_name($label, $name, "Live quiz monitor page action '{$id}'"),
            'url' => $url->out(false),
            'iconkey' => $icon ? (string) $icon->pix : '',
            'iconcomponent' => $icon ? (string) $icon->component : '',
            'newtab' => $newtab,
        ];
    }

    // Result, read by the monitor.

    /**
     * Declared actions, in declaration order.
     *
     * @return array[] List of ['id', 'label', 'url', 'iconkey', 'iconcomponent', 'newtab'].
     */
    public function get_actions(): array {
        return array_values($this->actions);
    }
}
