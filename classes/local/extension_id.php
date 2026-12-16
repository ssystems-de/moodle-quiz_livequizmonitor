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
 * Ids of the columns, filters and page actions that other plugins add to the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\local;

/**
 * Builds and checks the ids of the columns, filters and page actions that other plugins add.
 *
 * Plugins pass the component and the name separately; the id is "<component>-<name>", e.g.
 * "local_sebstatus-battery". The component is checked with PARAM_COMPONENT, the name with
 * PARAM_ALPHANUM. Both are checked, not cleaned: cleaning would give different names the
 * same id (e.g. "R1.01" and "R10.1" both become "R101").
 */
final class extension_id {
    /**
     * Build the id of a column, filter or page action of another plugin.
     *
     * @param string $component Component of the plugin, e.g. "local_sebstatus".
     * @param string $name Name of the column, filter or page action, letters and digits only.
     * @param string $kind What the id is for, used in error messages, e.g. "column", "filter" or "page action".
     * @return string Id "<component>-<name>".
     * @throws \coding_exception If the component or the name is invalid.
     */
    public static function make(string $component, string $name, string $kind): string {
        if (!self::is_valid_component($component)) {
            throw new \coding_exception("Invalid component '{$component}' for a live quiz monitor {$kind}");
        }
        self::check_name($name, $kind);
        return $component . '-' . $name;
    }

    /**
     * Check a name, e.g. of a column, a filter or a filter option.
     *
     * @param string $name Name, letters and digits only.
     * @param string $kind What the name is for, used in the error message.
     * @throws \coding_exception If the name is invalid.
     */
    public static function check_name(string $name, string $kind): void {
        if (!self::is_valid_name($name)) {
            throw new \coding_exception("Invalid name '{$name}' for a live quiz monitor {$kind}, use letters and digits only");
        }
    }

    /**
     * Whether an id, e.g. from a user preference or a request, is a valid id of this format.
     *
     * @param string $id Id to check.
     * @return bool
     */
    public static function is_valid(string $id): bool {
        $parts = explode('-', $id, 2);
        return count($parts) === 2 && self::is_valid_component($parts[0]) && self::is_valid_name($parts[1]);
    }

    /**
     * The label to show for a filter, filter option or page action: its name if the label is empty.
     *
     * @param string $label Label, already localised.
     * @param string $name Name to show instead of an empty label.
     * @param string $what What the label is for, used in the debugging message.
     * @return string
     */
    public static function label_or_name(string $label, string $name, string $what): string {
        if (trim($label) !== '') {
            return $label;
        }
        // The label may come from data, so this does not break the monitor.
        debugging("{$what} has no label, its name is shown instead", DEBUG_DEVELOPER);
        return $name;
    }

    /**
     * Whether a component name is valid.
     *
     * @param string $component Component name.
     * @return bool
     */
    protected static function is_valid_component(string $component): bool {
        // PARAM_COMPONENT alone accepts a trailing newline, because its pattern ends with "$".
        return $component !== '' && !str_contains($component, "\n") && clean_param($component, PARAM_COMPONENT) === $component;
    }

    /**
     * Whether a name is valid.
     *
     * @param string $name Name.
     * @return bool
     */
    protected static function is_valid_name(string $name): bool {
        return clean_param($name, PARAM_ALPHANUM) === $name && $name !== '';
    }
}
