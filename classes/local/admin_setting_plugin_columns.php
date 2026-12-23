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
 * Site setting to choose which columns of other plugins the live quiz monitor shows.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\local;

/**
 * Checkboxes to choose the columns of other plugins to show. Saves the ticked columns.
 *
 * By default, all the columns are ticked. The setting isn't shown, and counts as saved,
 * while no plugin declares any columns. Once a plugin does, the setting counts as new, so
 * Moodle asks the admin to save it during the upgrade, with all the columns ticked.
 */
class admin_setting_plugin_columns extends \admin_setting_configmulticheckbox {
    /**
     * By default, all the columns are shown.
     *
     * @return array<string, int> Column id => 1.
     */
    public function get_defaultsetting() {
        $this->load_choices();
        return array_fill_keys(array_keys($this->choices), 1);
    }

    /**
     * Get the ticked columns.
     *
     * Returns an empty array instead of null ("never saved") while there are no columns:
     * Moodle would ask the admin to save the setting after every upgrade, but there is nothing to save.
     *
     * @return array<string, int>|null Column id => 1, or null if never saved.
     */
    public function get_setting() {
        $setting = parent::get_setting();
        if ($setting === null && !$this->get_defaultsetting()) {
            return [];
        }
        return $setting;
    }
}
