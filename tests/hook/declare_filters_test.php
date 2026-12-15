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
 * Unit tests for the declare_filters hook of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use advanced_testcase;
use context_system;
use core\output\pix_icon;

/**
 * Tests for declaring filters and their options.
 *
 * @covers \quiz_livequizmonitor\hook\declare_filters
 */
final class declare_filters_test extends advanced_testcase {
    /**
     * Create the hook for a new quiz.
     *
     * @return declare_filters
     */
    private function create_hook(): declare_filters {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($quiz->cmid);
        return new declare_filters($course, $cm, $quiz);
    }

    /**
     * The hook hands out the monitored quiz.
     */
    public function test_monitor_data(): void {
        $hook = $this->create_hook();

        $this->assertSame((int) $hook->get_cm()->instance, (int) $hook->get_quiz()->id);
        $this->assertSame((int) $hook->get_cm()->course, (int) $hook->get_course()->id);
        $this->assertSame((int) $hook->get_cm()->id, (int) $hook->get_context()->instanceid);
    }

    /**
     * Without a quiz (e.g. for a site setting) the quiz data is null and the context is the system context.
     */
    public function test_without_quiz(): void {
        $hook = new declare_filters();

        $this->assertNull($hook->get_course());
        $this->assertNull($hook->get_cm());
        $this->assertNull($hook->get_quiz());
        $this->assertSame(context_system::instance()->id, $hook->get_context()->id);

        $hook->add_filter('local_sebstatus', 'battery', 'Battery');
        $hook->add_filter_option('local_sebstatus', 'battery', 'low', 'Low');
        $this->assertSame(['local_sebstatus-battery'], array_column($hook->get_filters(), 'id'));
    }

    /**
     * Course, course module and quiz are given together or not at all.
     */
    public function test_partial_quiz_data_throws(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Pass course, course module and quiz together, or none of them');
        new declare_filters($course);
    }

    /**
     * Filters and options are kept in declaration order, with their icons; one plugin may declare several filters.
     */
    public function test_filters_and_options_in_declaration_order(): void {
        $hook = $this->create_hook();

        $hook->add_filter('local_fixturetwo', 'parity', 'Parity');
        $hook->add_filter('quiz_livequizmonitor', 'position', 'Position');
        $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', 'Odd', new pix_icon('i/warning', '', 'moodle'));
        $hook->add_filter_option('local_fixturetwo', 'parity', 'even', 'Even');
        $hook->add_filter_option('quiz_livequizmonitor', 'position', 'first', 'First');
        $hook->add_filter('quiz_livequizmonitor', 'last', 'Last');
        $hook->add_filter_option('quiz_livequizmonitor', 'last', 'last', 'Last student');

        $this->assertSame([
            [
                'id' => 'local_fixturetwo-parity',
                'label' => 'Parity',
                'options' => [
                    ['id' => 'even', 'label' => 'Even', 'iconkey' => '', 'iconcomponent' => ''],
                ],
            ],
            [
                'id' => 'quiz_livequizmonitor-position',
                'label' => 'Position',
                'options' => [
                    ['id' => 'odd', 'label' => 'Odd', 'iconkey' => 'i/warning', 'iconcomponent' => 'moodle'],
                    ['id' => 'first', 'label' => 'First', 'iconkey' => '', 'iconcomponent' => ''],
                ],
            ],
            [
                'id' => 'quiz_livequizmonitor-last',
                'label' => 'Last',
                'options' => [
                    ['id' => 'last', 'label' => 'Last student', 'iconkey' => '', 'iconcomponent' => ''],
                ],
            ],
        ], $hook->get_filters());
    }

    /**
     * Without declarations the result is empty; a filter without options is left out but still declared.
     */
    public function test_filter_without_options_is_left_out(): void {
        $hook = $this->create_hook();
        $this->assertSame([], $hook->get_filters());

        $hook->add_filter('quiz_livequizmonitor', 'position', 'Position');

        $this->assertSame([], $hook->get_filters());
        $this->assertTrue($hook->has_filter('quiz_livequizmonitor', 'position'));
        $this->assertFalse($hook->has_option('quiz_livequizmonitor', 'position', 'odd'));
    }

    /**
     * has_filter() and has_option() report declared filters and options only.
     */
    public function test_has_filter_and_option(): void {
        $hook = $this->create_hook();
        $hook->add_filter('quiz_livequizmonitor', 'position', 'Position');
        $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', 'Odd');

        $this->assertTrue($hook->has_filter('quiz_livequizmonitor', 'position'));
        $this->assertFalse($hook->has_filter('quiz_livequizmonitor', 'other'));
        $this->assertFalse($hook->has_filter('local_other', 'position'));
        $this->assertTrue($hook->has_option('quiz_livequizmonitor', 'position', 'odd'));
        $this->assertFalse($hook->has_option('quiz_livequizmonitor', 'position', 'even'));
    }

    /**
     * Empty labels show the name instead, with a debugging message, so nothing disappears.
     */
    public function test_empty_labels_show_the_name(): void {
        $hook = $this->create_hook();

        $hook->add_filter('quiz_livequizmonitor', 'position', ' ');
        $this->assertDebuggingCalled(
            "Live quiz monitor filter 'quiz_livequizmonitor-position' has no label, its name is shown instead"
        );
        $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', '');
        $this->assertDebuggingCalled(
            "Live quiz monitor filter option 'quiz_livequizmonitor-position' 'odd' has no label, its name is shown instead"
        );

        $filters = $hook->get_filters();
        $this->assertSame('position', $filters[0]['label']);
        $this->assertSame('odd', $filters[0]['options'][0]['label']);
    }

    /**
     * Programming errors that do not depend on data.
     *
     * @return array[] Case => [callable that misuses the hook, expected message].
     */
    public static function programming_error_provider(): array {
        return [
            'invalid component' => [
                static fn(declare_filters $hook) => $hook->add_filter('Local_Bad', 'position', 'Bad'),
                "Invalid component 'Local_Bad' for a live quiz monitor filter",
            ],
            'component with a double underscore' => [
                static fn(declare_filters $hook) => $hook->add_filter('local__bad', 'position', 'Bad'),
                "Invalid component 'local__bad' for a live quiz monitor filter",
            ],
            'component with a trailing newline' => [
                static fn(declare_filters $hook) => $hook->add_filter("local_bad\n", 'position', 'Bad'),
                "Invalid component 'local_bad",
            ],
            'filter name with a dot' => [
                static fn(declare_filters $hook) => $hook->add_filter('quiz_livequizmonitor', 'R1.01', 'Room'),
                "Invalid name 'R1.01' for a live quiz monitor filter, use letters and digits only",
            ],
            'empty filter name' => [
                static fn(declare_filters $hook) => $hook->add_filter('quiz_livequizmonitor', '', 'Empty'),
                "Invalid name '' for a live quiz monitor filter",
            ],
            'duplicate filter' => [
                static function (declare_filters $hook): void {
                    $hook->add_filter('quiz_livequizmonitor', 'position', 'Position');
                    $hook->add_filter('quiz_livequizmonitor', 'position', 'Again');
                },
                "Live quiz monitor filter 'quiz_livequizmonitor-position' is already declared",
            ],
            'option name with a space' => [
                static function (declare_filters $hook): void {
                    $hook->add_filter('quiz_livequizmonitor', 'room', 'Room');
                    $hook->add_filter_option('quiz_livequizmonitor', 'room', 'Room 3', 'Room 3');
                },
                "Invalid name 'Room 3' for a live quiz monitor filter option, use letters and digits only",
            ],
            'option of a filter that is not declared' => [
                static fn(declare_filters $hook) => $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', 'Odd'),
                "Live quiz monitor filter 'quiz_livequizmonitor-position' is not declared, declare it before its options",
            ],
            'duplicate option' => [
                static function (declare_filters $hook): void {
                    $hook->add_filter('quiz_livequizmonitor', 'position', 'Position');
                    $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', 'Odd');
                    $hook->add_filter_option('quiz_livequizmonitor', 'position', 'odd', 'Again');
                },
                "Live quiz monitor filter 'quiz_livequizmonitor-position' already has an option 'odd'",
            ],
        ];
    }

    /**
     * Programming errors throw a coding_exception.
     *
     * @dataProvider programming_error_provider
     * @param callable $misuse Callable that misuses the hook.
     * @param string $message Expected part of the exception message.
     */
    public function test_programming_errors_throw(callable $misuse, string $message): void {
        $hook = $this->create_hook();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        $misuse($hook);
    }
}
