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
 * Hook callbacks of the first test component (format of a db/hooks.php file).
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \quiz_livequizmonitor\hook\declare_filters::class,
        'callback' => [\quiz_livequizmonitor\tests\extension_callbacks::class, 'declare_filters'],
    ],
    [
        'hook' => \quiz_livequizmonitor\hook\extend_rows::class,
        'callback' => [\quiz_livequizmonitor\tests\extension_callbacks::class, 'extend_rows'],
    ],
    [
        'hook' => \quiz_livequizmonitor\hook\declare_page_actions::class,
        'callback' => [\quiz_livequizmonitor\tests\extension_callbacks::class, 'declare_page_actions'],
    ],
    [
        'hook' => \quiz_livequizmonitor\hook\before_monitor_page_render::class,
        'callback' => [\quiz_livequizmonitor\tests\extension_callbacks::class, 'before_monitor_page_render'],
    ],
];
