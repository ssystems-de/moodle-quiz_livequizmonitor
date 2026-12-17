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
 * Unit tests for extension_id.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\local;

use advanced_testcase;

/**
 * Tests for building and checking the ids of columns, filters and page actions of other plugins.
 *
 * @covers \quiz_livequizmonitor\local\extension_id
 */
final class extension_id_test extends advanced_testcase {
    /**
     * Valid component and name give "<component>-<name>"; upper case letters are allowed in the name.
     */
    public function test_make(): void {
        $this->assertSame('local_sebstatus-battery', extension_id::make('local_sebstatus', 'battery', 'column'));
        $this->assertSame('quiz_livequizmonitor-Room2', extension_id::make('quiz_livequizmonitor', 'Room2', 'filter'));
    }

    /**
     * Invalid components and names.
     *
     * @return array[] Case => [component, name, expected message].
     */
    public static function invalid_provider(): array {
        return [
            'upper case component' => ['Local_x', 'battery', "Invalid component 'Local_x' for a live quiz monitor column"],
            'double underscore' => ['local__x', 'battery', "Invalid component 'local__x' for a live quiz monitor column"],
            'trailing underscore' => ['local_', 'battery', "Invalid component 'local_' for a live quiz monitor column"],
            'trailing newline in component' => ["local_sebstatus\n", 'battery', "Invalid component 'local_sebstatus"],
            'one letter plugin name' => ['local_x', 'battery', "Invalid component 'local_x' for a live quiz monitor column"],
            'dash in component' => ['local-sebstatus', 'battery', "Invalid component 'local-sebstatus'"],
            'empty component' => ['', 'battery', "Invalid component '' for a live quiz monitor column"],
            'dot in name' => ['local_sebstatus', 'R1.01', "Invalid name 'R1.01' for a live quiz monitor column"],
            'space in name' => ['local_sebstatus', 'Room 3', "Invalid name 'Room 3' for a live quiz monitor column"],
            'dash in name' => ['local_sebstatus', 'low-battery', "Invalid name 'low-battery' for a live quiz monitor column"],
            'underscore in name' => ['local_sebstatus', 'low_battery', "Invalid name 'low_battery' for a live quiz monitor column"],
            'trailing newline in name' => ['local_sebstatus', "battery\n", "Invalid name 'battery"],
            'empty name' => ['local_sebstatus', '', "Invalid name '' for a live quiz monitor column"],
        ];
    }

    /**
     * Invalid components and names throw a coding_exception: they are checked, not cleaned.
     *
     * @dataProvider invalid_provider
     * @param string $component Component.
     * @param string $name Name.
     * @param string $message Expected part of the exception message.
     */
    public function test_make_throws_for_invalid_input(string $component, string $name, string $message): void {
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        extension_id::make($component, $name, 'column');
    }

    /**
     * Ids from the browser are valid only in the format make() produces.
     */
    public function test_is_valid(): void {
        $this->assertTrue(extension_id::is_valid('local_sebstatus-battery'));
        $this->assertTrue(extension_id::is_valid('quiz_livequizmonitor-Room2'));
        $this->assertFalse(extension_id::is_valid("local_sebstatus-battery\n"));
        $this->assertFalse(extension_id::is_valid('Local_sebstatus-battery'));
        $this->assertFalse(extension_id::is_valid('local__x-battery'));
        $this->assertFalse(extension_id::is_valid("local_sebstatus\n-battery"));
        $this->assertFalse(extension_id::is_valid('local_sebstatus-low-battery'));
        $this->assertFalse(extension_id::is_valid('local_sebstatus-'));
        $this->assertFalse(extension_id::is_valid('battery'));
        $this->assertFalse(extension_id::is_valid(''));
    }

    /**
     * A label is used as it is; an empty one is replaced by the name, with a debugging message.
     */
    public function test_label_or_name(): void {
        $this->assertSame('Battery', extension_id::label_or_name('Battery', 'battery', 'Test filter'));
        $this->assertDebuggingNotCalled();

        foreach (['', ' '] as $empty) {
            $this->assertSame('battery', extension_id::label_or_name($empty, 'battery', 'Test filter'));
            $this->assertDebuggingCalled('Test filter has no label, its name is shown instead');
        }
    }
}
