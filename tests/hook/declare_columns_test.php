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
 * Tests for the declare_columns hook.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use advanced_testcase;
use context_system;

/**
 * Tests for declaring columns.
 *
 * @covers \quiz_livequizmonitor\hook\declare_columns
 */
final class declare_columns_test extends advanced_testcase {
    /**
     * With a quiz, the hook hands out the monitored quiz.
     */
    public function test_monitor_data(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($quiz->cmid);

        $hook = new declare_columns($course, $cm, $quiz);

        $this->assertSame($course, $hook->get_course());
        $this->assertSame($cm, $hook->get_cm());
        $this->assertSame($quiz, $hook->get_quiz());
        $this->assertSame((int) $cm->id, (int) $hook->get_context()->instanceid);
    }

    /**
     * Without a quiz (for the site setting) the quiz data is null and the context is the system context.
     */
    public function test_without_quiz(): void {
        $hook = new declare_columns();

        $this->assertNull($hook->get_course());
        $this->assertNull($hook->get_cm());
        $this->assertNull($hook->get_quiz());
        $this->assertSame(context_system::instance()->id, $hook->get_context()->id);
    }

    /**
     * Course, course module and quiz are given together or not at all.
     */
    public function test_partial_quiz_data_throws(): void {
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Pass course, course module and quiz together, or none of them');
        new declare_columns((object) ['id' => 1]);
    }

    /**
     * Columns are kept in declaration order.
     */
    public function test_columns_in_declaration_order(): void {
        $hook = new declare_columns();
        $this->assertSame([], $hook->get_columns());

        $hook->add_column('local_timetable', 'room', 'Room');
        $hook->add_column('local_sebstatus', 'battery', 'Battery', true);

        $this->assertSame([
            ['id' => 'local_timetable-room', 'label' => 'Room', 'defaulthidden' => false],
            ['id' => 'local_sebstatus-battery', 'label' => 'Battery', 'defaulthidden' => true],
        ], $hook->get_columns());
        $this->assertTrue($hook->has_column('local_timetable', 'room'));
        $this->assertFalse($hook->has_column('local_timetable', 'battery'));
    }

    /**
     * An empty label shows the name instead, with a debugging message.
     */
    public function test_empty_label_shows_the_name(): void {
        $hook = new declare_columns();

        $hook->add_column('local_timetable', 'room', ' ');

        $this->assertDebuggingCalled("Live quiz monitor column 'local_timetable-room' has no label, its name is shown instead");
        $this->assertSame('room', $hook->get_columns()[0]['label']);
    }

    /**
     * Programming errors that do not depend on data.
     *
     * @return array[] Case => [component, column name, expected message].
     */
    public static function programming_error_provider(): array {
        return [
            'invalid component' => ['Local_Bad', 'seat', "Invalid component 'Local_Bad' for a live quiz monitor column"],
            'invalid name' => [
                'local_timetable',
                'R1.01',
                "Invalid name 'R1.01' for a live quiz monitor column, use letters and digits only",
            ],
            'name with a trailing newline' => ['local_timetable', "seat\n", "Invalid name 'seat"],
            'duplicate column' => [
                'local_timetable',
                'room',
                "Live quiz monitor column 'local_timetable-room' is already declared",
            ],
        ];
    }

    /**
     * Programming errors throw a coding_exception.
     *
     * @dataProvider programming_error_provider
     * @param string $component Component to declare the column with.
     * @param string $column Column name.
     * @param string $message Expected part of the exception message.
     */
    public function test_programming_errors_throw(string $component, string $column, string $message): void {
        $hook = new declare_columns();
        $hook->add_column('local_timetable', 'room', 'Room');

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        $hook->add_column($component, $column, 'Label');
    }
}
