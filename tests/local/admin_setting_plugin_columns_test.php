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
 * Tests for the site setting to choose the columns of other plugins.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\local;

use advanced_testcase;
use quiz_livequizmonitor\hook\declare_columns;
use quiz_livequizmonitor\tests\extension_callbacks;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Tests for the site setting to choose the columns of other plugins.
 *
 * @covers \quiz_livequizmonitor\local\admin_setting_plugin_columns
 * @covers \quiz_livequizmonitor\local\column_helper
 */
final class admin_setting_plugin_columns_test extends advanced_testcase {
    /** @var string Id of the first fixture column. */
    private const ROOM = 'quiz_livequizmonitor-room';

    /** @var string Id of the second fixture column. */
    private const SEAT = 'quiz_livequizmonitor-seat';

    /**
     * Use the fixture callbacks only.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Installing or upgrading a plugin that declares columns saves the setting; start as if it was never saved.
        unset_config(column_helper::SETTING_PLUGINCOLUMNS, 'quiz_livequizmonitor');
        extension_callbacks::reset();
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
        ]));
    }

    /**
     * Declare columns of the fixture plugin.
     *
     * @param string[] $columns Column labels, by column name.
     */
    private function declare_columns(array $columns): void {
        extension_callbacks::$config[extension_callbacks::COMPONENT]['columns'] = array_map(
            static fn(string $name, string $label): array => ['quiz_livequizmonitor', $name, $label, false],
            array_keys($columns),
            $columns
        );
    }

    /**
     * Create the setting, like settings.php.
     *
     * @return admin_setting_plugin_columns
     */
    private function create_setting(): admin_setting_plugin_columns {
        return new admin_setting_plugin_columns(
            'quiz_livequizmonitor/' . column_helper::SETTING_PLUGINCOLUMNS,
            'Columns',
            '',
            null,
            fn() => column_helper::get_extension_column_choices()
        );
    }

    /**
     * The choices are declared without a quiz. Their labels include the component and are escaped.
     */
    public function test_choices(): void {
        $this->declare_columns(['room' => 'Room <1>', 'seat' => 'Seat']);

        $this->assertSame(
            [self::ROOM => 'Room &lt;1&gt; (quiz_livequizmonitor)', self::SEAT => 'Seat (quiz_livequizmonitor)'],
            column_helper::get_extension_column_choices()
        );
        $this->assertSame(0, extension_callbacks::$calls[declare_columns::class][0]['quizid']);
    }

    /**
     * All columns are ticked until the setting is saved, and the setting counts as new.
     */
    public function test_default_shows_all_columns(): void {
        $this->declare_columns(['room' => 'Room', 'seat' => 'Seat']);
        $setting = $this->create_setting();

        $this->assertNull($setting->get_setting());
        $this->assertSame([self::ROOM => 1, self::SEAT => 1], $setting->get_defaultsetting());
        $this->assertNull(column_helper::get_chosen_extension_columns());

        // As during the upgrade.
        $this->assertSame('', $setting->write_setting($setting->get_defaultsetting()));
        $this->assertSame([self::ROOM, self::SEAT], column_helper::get_chosen_extension_columns());
    }

    /**
     * Ticked columns are saved; columns declared later are not ticked.
     */
    public function test_save_and_declare_another_column(): void {
        $this->declare_columns(['room' => 'Room', 'seat' => 'Seat']);

        // The form always sends 'xxxxx', even if nothing is ticked.
        $this->assertSame('', $this->create_setting()->write_setting(['xxxxx' => '1', self::ROOM => '1']));

        $this->assertSame([self::ROOM], column_helper::get_chosen_extension_columns());
        $this->assertSame([self::ROOM => 1], $this->create_setting()->get_setting());

        $this->declare_columns(['room' => 'Room', 'seat' => 'Seat', 'desk' => 'Desk']);
        $this->assertSame([self::ROOM => 1], $this->create_setting()->get_setting());
    }

    /**
     * All the columns can be switched off, and on again.
     */
    public function test_switch_all_columns_off_and_on(): void {
        $this->declare_columns(['room' => 'Room', 'seat' => 'Seat']);

        $this->create_setting()->write_setting(['xxxxx' => '1']);
        $this->assertSame([], column_helper::get_chosen_extension_columns());
        $this->assertSame([], $this->create_setting()->get_setting());

        $this->create_setting()->write_setting([self::ROOM => '1', self::SEAT => '1']);
        $this->assertSame([self::ROOM, self::SEAT], column_helper::get_chosen_extension_columns());
    }

    /**
     * Without any columns, nothing is shown or saved, and the setting doesn't count as new.
     *
     * Moodle asks the admin to save new settings (null) after an upgrade, which wouldn't be possible.
     */
    public function test_without_columns(): void {
        $setting = $this->create_setting();

        $this->assertSame([], $setting->get_setting());
        $this->assertSame('', $setting->output_html([]));
        $this->assertSame('', $setting->write_setting(['xxxxx' => '1']));
        $this->assertFalse(get_config('quiz_livequizmonitor', column_helper::SETTING_PLUGINCOLUMNS));
        $this->assertNull(column_helper::get_chosen_extension_columns());
    }
}
