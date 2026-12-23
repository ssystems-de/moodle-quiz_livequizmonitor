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
 * Unit tests for the extend_rows hook of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use advanced_testcase;
use quiz_livequizmonitor\local\column_helper;
use quiz_livequizmonitor\local\manager\extend_time_manager;
use quiz_livequizmonitor\local\manager\monitor_manager;
use quiz_livequizmonitor\tests\extension_callbacks;
use quiz_livequizmonitor\tests\extension_callbacks_second;

/**
 * Tests for the hook dispatch and the extension data in the monitor state.
 *
 * @covers \quiz_livequizmonitor\hook\extend_rows
 * @covers \quiz_livequizmonitor\hook\declare_columns
 * @covers \quiz_livequizmonitor\hook\declare_filters
 * @covers \quiz_livequizmonitor\local\manager\monitor_manager
 */
final class extend_rows_test extends advanced_testcase {
    /** @var string First test component. */
    private const FIRST = extension_callbacks::COMPONENT;

    /** @var string Second test component. */
    private const SECOND = extension_callbacks_second::COMPONENT;

    /** @var \stdClass Course. */
    private $course;

    /** @var \cm_info Quiz course module. */
    private $cm;

    /** @var \stdClass Quiz. */
    private $quiz;

    /** @var \stdClass[] Students ordered by name: Anna, Bert, Carl. */
    private $students;

    /**
     * Reset the fixture callbacks and inject a hook manager with both test components.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Installing or upgrading a plugin that declares columns saves the setting; start as if it was never saved.
        unset_config(column_helper::SETTING_PLUGINCOLUMNS, 'quiz_livequizmonitor');
        extension_callbacks::reset();
        $this->use_hook_files([
            self::FIRST => __DIR__ . '/../fixtures/extension_hooks.php',
            self::SECOND => __DIR__ . '/../fixtures/extension_hooks_second.php',
        ]);
    }

    /**
     * Replace the hook manager with one that only knows the given callback files.
     *
     * @param array $componentfiles Component => hook callback file.
     */
    private function use_hook_files(array $componentfiles): void {
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance($componentfiles));
    }

    /**
     * Create a course with a quiz and three students, and log in as admin.
     *
     * @param array $quizoptions Extra quiz options (e.g. groupmode).
     */
    private function create_quiz_with_students(array $quizoptions = []): void {
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->quiz = $generator->create_module('quiz', ['course' => $this->course->id] + $quizoptions);
        $this->cm = get_fast_modinfo($this->course)->get_cm($this->quiz->cmid);

        $this->students = [];
        foreach (['Anna', 'Bert', 'Carl'] as $firstname) {
            $student = $generator->create_user(['firstname' => $firstname, 'lastname' => 'Student']);
            $generator->enrol_user($student->id, $this->course->id, 'student');
            $this->students[] = $student;
        }
        $this->setAdminUser();
    }

    /**
     * Build the monitor state.
     *
     * @param string $sortcolumn Sort column.
     * @param string $sortdirection Sort direction.
     * @return \stdClass
     */
    private function get_state(string $sortcolumn = 'status', string $sortdirection = 'asc'): \stdClass {
        return monitor_manager::get_state($this->course, $this->cm, $this->quiz, 0, $sortcolumn, $sortdirection);
    }

    /**
     * Create the hook directly, with minimal rows for the students.
     *
     * @return extend_rows
     */
    private function create_hook(): extend_rows {
        $rows = array_map(
            static fn($student): \stdClass => (object) ['userid' => (int) $student->id, 'fullname' => fullname($student)],
            $this->students
        );
        return new extend_rows($this->course, $this->cm, $this->quiz, 0, $rows);
    }

    /**
     * Index the state rows by user id.
     *
     * @param \stdClass $state Monitor state.
     * @return \stdClass[]
     */
    private function rows_by_userid(\stdClass $state): array {
        return array_column($state->students, null, 'userid');
    }

    /**
     * Number of calls of the extend_rows hook by a component.
     *
     * @param string $component Component.
     * @return int
     */
    private function count_calls(string $component): int {
        return count(array_filter(
            extension_callbacks::$calls[extend_rows::class] ?? [],
            static fn(array $call): bool => $call['component'] === $component
        ));
    }

    /**
     * Without callbacks the state has empty extension fields (FR-006).
     */
    public function test_state_without_callbacks_has_empty_extension_fields(): void {
        $this->use_hook_files([]);
        $this->create_quiz_with_students();

        $state = $this->get_state();

        $this->assertSame([], $state->extensioncolumns);
        $this->assertSame([], $state->filters);
        $this->assertCount(3, $state->students);
        foreach ($state->students as $row) {
            $this->assertSame([], $row->extensioncells);
            $this->assertSame('', $row->highlight);
            $this->assertSame([], $row->extensionactions);
            $this->assertSame([], $row->filtermatches);
        }
    }

    /**
     * The hook is called once per state build and callback, with all students at once (SC-005).
     */
    public function test_hook_called_once_per_state(): void {
        $this->create_quiz_with_students();

        $this->get_state();

        $userids = array_map(static fn($student): int => (int) $student->id, $this->students);
        sort($userids);
        $this->assertSame(1, $this->count_calls(self::FIRST));
        $this->assertSame(1, $this->count_calls(self::SECOND));
        $received = extension_callbacks::$calls[extend_rows::class][0]['userids'];
        sort($received);
        $this->assertSame($userids, $received);
    }

    /**
     * get_student_rows() hands out new objects with the public fields only.
     */
    public function test_get_student_rows(): void {
        $this->create_quiz_with_students();
        $userid = (int) $this->students[0]->id;
        $row = (object) [
            'userid' => $userid,
            'fullname' => 'Anna Student',
            'email' => '',
            'status' => monitor_manager::STATUS_IDLE,
            'attemptid' => 42,
            'attemptendat' => 1700000000,
            'endtime' => 1700000000,
            'timeremaining' => 300,
            'progressanswered' => 2,
            'progresstotal' => 5,
            'statusclass' => 'internal',
            'searchtext' => 'internal',
            'hasnote' => false,
        ];
        $hook = new extend_rows($this->course, $this->cm, $this->quiz, 0, [$row]);

        $rows = $hook->get_student_rows();
        $this->assertSame([$userid], array_keys($rows));
        $this->assertEquals((object) [
            'userid' => $userid,
            'fullname' => 'Anna Student',
            'email' => '',
            'status' => monitor_manager::STATUS_IDLE,
            'attemptid' => 42,
            'attemptendat' => 1700000000,
            'endtime' => 1700000000,
            'timeremaining' => 300,
            'progressanswered' => 2,
            'progresstotal' => 5,
        ], $rows[$userid]);
        $this->assertSame([$userid], $hook->get_userids());

        // Changes by one callback reach neither the monitor row nor the next callback.
        $rows[$userid]->status = 'changed';
        $this->assertSame(monitor_manager::STATUS_IDLE, $row->status);
        $this->assertSame(monitor_manager::STATUS_IDLE, $hook->get_student_rows()[$userid]->status);

        // Users who are not shown in the monitor are ignored silently.
        $hook->set_highlight($userid + 1000, extend_rows::SEVERITY_INFO);
        $this->assertDebuggingNotCalled();
        $this->assertSame([], $hook->get_highlights());
    }

    /**
     * Exceptions thrown by a callback are not caught, as with any other Moodle hook.
     */
    public function test_failing_callback_exception_is_not_caught(): void {
        $this->create_quiz_with_students();
        extension_callbacks::$config[self::FIRST] = [
            'throw' => true,
        ];

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Fixture failure in extend_rows');
        $this->get_state();
    }

    /**
     * Callbacks disabled by the admin are not called.
     */
    public function test_disabled_callback_is_not_called(): void {
        global $CFG;

        $CFG->hooks_callback_overrides = [
            extend_rows::class => [
                extension_callbacks::class . '::extend_rows' => ['disabled' => true],
            ],
        ];
        // The hook manager reads the overrides when it is created.
        $this->use_hook_files([
            self::FIRST => __DIR__ . '/../fixtures/extension_hooks.php',
            self::SECOND => __DIR__ . '/../fixtures/extension_hooks_second.php',
        ]);
        $this->create_quiz_with_students();

        $this->get_state();

        $this->assertSame(0, $this->count_calls(self::FIRST));
        $this->assertSame(1, $this->count_calls(self::SECOND));
    }

    /**
     * Hooks only receive the students the user may see (FR-004).
     */
    public function test_hooks_only_receive_visible_students(): void {
        $this->create_quiz_with_students(['groupmode' => SEPARATEGROUPS]);
        $generator = $this->getDataGenerator();
        $groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->students[0]->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->students[1]->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->students[2]->id]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $this->course->id, 'teacher');
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);

        monitor_manager::get_state($this->course, $this->cm, $this->quiz, $groupa->id);

        $received = extension_callbacks::$calls[extend_rows::class][0]['userids'];
        sort($received);
        $expected = [(int) $this->students[0]->id, (int) $this->students[1]->id];
        sort($expected);
        $this->assertSame($expected, $received);
    }

    /**
     * The bulk extend lookup does not run the extension hooks, not even the filter declaration.
     */
    public function test_extendable_userids_skip_hooks(): void {
        $this->create_quiz_with_students();

        extend_time_manager::get_extendable_userids($this->course, $this->cm, $this->quiz, 0);

        $this->assertSame([], extension_callbacks::$calls);
    }

    /**
     * Columns are kept in declaration order; a column without a label shows its name, with debugging,
     * and keeps its values.
     */
    public function test_column_declaration(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [
                ['quiz_livequizmonitor', 'fixture', 'Fixture', false],
                ['quiz_livequizmonitor', 'empty', '  ', false],
                ['quiz_livequizmonitor', 'second', 'Second', true],
            ],
            'values' => [['quiz_livequizmonitor', 'empty', $anna, 'x', null, false]],
        ];
        extension_callbacks::$config[self::SECOND] = [
            'columns' => [['local_fixturetwo', 'fixture', 'Other plugin', false]],
        ];

        $state = $this->get_state();
        $this->assertDebuggingCalledCount(1);

        $this->assertSame([
            ['id' => 'quiz_livequizmonitor-fixture', 'label' => 'Fixture', 'defaulthidden' => false],
            ['id' => 'quiz_livequizmonitor-empty', 'label' => 'empty', 'defaulthidden' => false],
            ['id' => 'quiz_livequizmonitor-second', 'label' => 'Second', 'defaulthidden' => true],
            ['id' => 'local_fixturetwo-fixture', 'label' => 'Other plugin', 'defaulthidden' => false],
        ], $state->extensioncolumns);

        $cells = $this->rows_by_userid($state)[$anna]->extensioncells;
        $this->assertSame(['quiz_livequizmonitor-empty'], array_column($cells, 'column'));
        $this->assertSame(['x'], array_column($cells, 'display'));
    }

    /**
     * A plugin can declare a column for some quizzes only: other quizzes don't show the column or its
     * values, but the site admin can always choose it.
     */
    public function test_column_declared_for_some_quizzes(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        $roomcolumn = self::FIRST . '-room';
        $seatcolumn = self::FIRST . '-seat';

        // A second quiz in the same course, so with the same students.
        $otherquiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $othercm = get_fast_modinfo($this->course)->get_cm($otherquiz->cmid);

        // Both quizzes have the "Room" column, but only the first one has "Seat".
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [[self::FIRST, 'room', 'Room', false], [self::FIRST, 'seat', 'Seat', false]],
            'columnquizids' => ['seat' => [(int) $this->quiz->id]],
            'values' => [
                [self::FIRST, 'room', $anna, 'Main hall', null, false],
                [self::FIRST, 'seat', $anna, 'A12', null, false],
            ],
        ];

        // The first quiz has both columns.
        $state = $this->get_state();
        $row = $this->rows_by_userid($state)[$anna];
        $this->assertSame([$roomcolumn, $seatcolumn], array_column($state->extensioncolumns, 'id'));
        $this->assertSame([$roomcolumn, $seatcolumn], array_column($row->extensioncells, 'column'));
        $this->assertStringContainsString('a12', $row->searchtext);

        // The second quiz has only "Room", and Anna can't be found by her seat.
        $otherstate = monitor_manager::get_state($this->course, $othercm, $otherquiz, 0, 'status', 'asc');
        $otherrow = $this->rows_by_userid($otherstate)[$anna];
        $this->assertSame([$roomcolumn], array_column($otherstate->extensioncolumns, 'id'));
        $this->assertSame([$roomcolumn], array_column($otherrow->extensioncells, 'column'));
        $this->assertStringNotContainsString('a12', $otherrow->searchtext);

        // The settings page offers both columns.
        $this->assertSame([$roomcolumn, $seatcolumn], array_keys(column_helper::get_extension_column_choices()));
    }

    /**
     * The declaration hook runs once per state build and callback, with the quiz.
     */
    public function test_columns_declared_once_per_state(): void {
        $this->create_quiz_with_students();

        $this->get_state();

        $calls = extension_callbacks::$calls[declare_columns::class];
        $this->assertSame([self::FIRST, self::SECOND], array_column($calls, 'component'));
        $this->assertSame([(int) $this->quiz->id, (int) $this->quiz->id], array_column($calls, 'quizid'));
    }

    /**
     * extend_rows reports the columns that are declared and not switched off, and none without a declaration.
     */
    public function test_is_column_enabled(): void {
        $this->create_quiz_with_students();

        // No columns are declared.
        $this->assertFalse($this->create_hook()->is_column_enabled(self::FIRST, 'room'));

        // Two columns are declared, and the site admin switched off "Seat".
        $columns = new declare_columns($this->course, $this->cm, $this->quiz);
        $columns->add_column(self::FIRST, 'room', 'Room');
        $columns->add_column(self::FIRST, 'seat', 'Seat');
        $disabledcolumns = [self::FIRST . '-seat'];
        $hook = new extend_rows($this->course, $this->cm, $this->quiz, 0, [], null, $columns, $disabledcolumns);

        $this->assertTrue($hook->is_column_enabled(self::FIRST, 'room'));
        $this->assertFalse($hook->is_column_enabled(self::FIRST, 'seat'));

        // A column that isn't declared, and a declared name with another plugin's component.
        $this->assertFalse($hook->is_column_enabled(self::FIRST, 'other'));
        $this->assertFalse($hook->is_column_enabled(self::SECOND, 'room'));
    }

    /**
     * A column that the site admin switched off is left out, and its values are ignored silently,
     * so students can't be found by a value that isn't shown.
     */
    public function test_switched_off_column(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [[self::FIRST, 'room', 'Room', false], [self::FIRST, 'seat', 'Seat', false]],
            'values' => [
                [self::FIRST, 'room', $anna, 'Main hall', null, false],
                [self::FIRST, 'seat', $anna, 'A12', null, false],
                [self::FIRST, 'seat', $anna, '<b>A12</b>', null, true],
            ],
        ];
        // The site admin ticked only "Room", so "Seat" is switched off.
        set_config('plugincolumns', self::FIRST . '-room', 'quiz_livequizmonitor');

        $state = $this->get_state();
        $this->assertDebuggingNotCalled();

        $row = $this->rows_by_userid($state)[$anna];
        $this->assertSame([self::FIRST . '-room'], array_column($state->extensioncolumns, 'id'));
        $this->assertSame([self::FIRST . '-room'], array_column($row->extensioncells, 'column'));
        $this->assertStringContainsString('main hall', $row->searchtext);
        $this->assertStringNotContainsString('a12', $row->searchtext);
    }

    /**
     * Programming errors that do not depend on data.
     *
     * @return array[] Case => [callable that misuses the hook, expected message].
     */
    public static function programming_error_provider(): array {
        return [
            'value with an invalid column name' => [
                static fn(extend_rows $hook, int $userid) => $hook->set_value('quiz_livequizmonitor', 'R1.01', $userid, 'x'),
                "Invalid name 'R1.01' for a live quiz monitor column, use letters and digits only",
            ],
            'text value for undeclared column' => [
                static fn(extend_rows $hook, int $userid) => $hook->set_value('quiz_livequizmonitor', 'unknown', $userid, 'x'),
                "Live quiz monitor column 'quiz_livequizmonitor-unknown' is not declared",
            ],
            'html value for undeclared column' => [
                static fn(extend_rows $hook, int $userid) => $hook->set_html_value(
                    'quiz_livequizmonitor',
                    'unknown',
                    $userid,
                    'x',
                ),
                "Live quiz monitor column 'quiz_livequizmonitor-unknown' is not declared",
            ],
            'unknown severity' => [
                static fn(extend_rows $hook, int $userid) => $hook->set_highlight($userid, 'critical'),
                "Unknown live quiz monitor row severity 'critical'",
            ],
            'unknown severity for a user not shown' => [
                static fn(extend_rows $hook, int $userid) => $hook->set_highlight($userid + 1000, 'critical'),
                "Unknown live quiz monitor row severity 'critical'",
            ],
            'match for an undeclared filter' => [
                static fn(extend_rows $hook, int $userid) => $hook->add_filter_match(
                    'quiz_livequizmonitor',
                    'position',
                    'odd',
                    $userid,
                ),
                "Live quiz monitor filter 'quiz_livequizmonitor-position' is not declared",
            ],
            'match for an undeclared filter and a user not shown' => [
                static fn(extend_rows $hook, int $userid) => $hook->add_filter_match(
                    'quiz_livequizmonitor',
                    'position',
                    'odd',
                    $userid + 1000,
                ),
                "Live quiz monitor filter 'quiz_livequizmonitor-position' is not declared",
            ],
            'match with an invalid component' => [
                static fn(extend_rows $hook, int $userid) => $hook->add_filter_match('Local_Bad', 'position', 'odd', $userid),
                "Invalid component 'Local_Bad' for a live quiz monitor filter",
            ],
        ];
    }

    /**
     * Programming errors throw a coding_exception, whatever the data.
     *
     * @dataProvider programming_error_provider
     * @param callable $misuse Callable that misuses the hook.
     * @param string $message Expected part of the exception message.
     */
    public function test_programming_errors_throw(callable $misuse, string $message): void {
        $this->create_quiz_with_students();
        $hook = $this->create_hook();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        $misuse($hook, (int) $this->students[0]->id);
    }

    /**
     * A programming error in a callback is not caught, like any other exception in a hook.
     */
    public function test_programming_error_reaches_monitor(): void {
        $this->create_quiz_with_students();
        extension_callbacks::$config[self::FIRST] = [
            'values' => [['quiz_livequizmonitor', 'unknown', (int) $this->students[0]->id, 'x', null, false]],
        ];

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage("Live quiz monitor column 'quiz_livequizmonitor-unknown' is not declared");
        $this->get_state();
    }

    /**
     * Plain values are escaped, HTML values are cleaned (FR-015).
     */
    public function test_values_are_escaped_and_cleaned(): void {
        $this->create_quiz_with_students();
        [$anna, $bert] = [(int) $this->students[0]->id, (int) $this->students[1]->id];
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [['quiz_livequizmonitor', 'fixture', 'Fixture', false]],
            'values' => [
                ['quiz_livequizmonitor', 'fixture', $anna, '<b>bold</b>', null, false],
                ['quiz_livequizmonitor', 'fixture', $bert, '<b onclick="alert(1)">bold</b><script>alert(2)</script>', null, true],
            ],
        ];

        $rows = $this->rows_by_userid($this->get_state());

        $this->assertSame('&lt;b&gt;bold&lt;/b&gt;', $rows[$anna]->extensioncells[0]['display']);
        $html = $rows[$bert]->extensioncells[0]['display'];
        $this->assertStringContainsString('<b>bold</b>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame('bold', $rows[$bert]->extensioncells[0]['sortvalue']);
        $this->assertFalse($rows[$bert]->extensioncells[0]['sortnumeric']);
    }

    /**
     * Values for users who are not shown in the monitor are ignored silently.
     */
    public function test_values_for_unknown_users_are_ignored(): void {
        $this->create_quiz_with_students();
        $outsider = $this->getDataGenerator()->create_user();
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [['quiz_livequizmonitor', 'fixture', 'Fixture', false]],
            'values' => [['quiz_livequizmonitor', 'fixture', (int) $outsider->id, 'x', null, false]],
        ];

        $state = $this->get_state();
        $this->assertDebuggingNotCalled();

        foreach ($state->students as $row) {
            $this->assertSame([], $row->extensioncells);
        }
    }

    /**
     * Rows sort by an extension column; rows without a value sort last in both directions.
     */
    public function test_sort_by_extension_column(): void {
        $this->create_quiz_with_students();
        [$anna, $bert, $carl] = array_map(static fn($student): int => (int) $student->id, $this->students);
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [['quiz_livequizmonitor', 'fixture', 'Fixture', false]],
            'values' => [
                ['quiz_livequizmonitor', 'fixture', $anna, 'ten', 10, false],
                ['quiz_livequizmonitor', 'fixture', $bert, 'nine', 9, false],
            ],
        ];

        $asc = array_column($this->get_state('quiz_livequizmonitor-fixture', 'asc')->students, 'userid');
        $this->assertSame([$bert, $anna, $carl], $asc);

        $desc = array_column($this->get_state('quiz_livequizmonitor-fixture', 'desc')->students, 'userid');
        $this->assertSame([$anna, $bert, $carl], $desc);
    }

    /**
     * Without a sort value, rows sort by the displayed text.
     */
    public function test_sort_by_display_text(): void {
        $this->create_quiz_with_students();
        [$anna, $bert, $carl] = array_map(static fn($student): int => (int) $student->id, $this->students);
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [['quiz_livequizmonitor', 'fixture', 'Fixture', false]],
            'values' => [
                ['quiz_livequizmonitor', 'fixture', $anna, 'Zebra', null, false],
                ['quiz_livequizmonitor', 'fixture', $bert, '<i>apple</i>', null, true],
                ['quiz_livequizmonitor', 'fixture', $carl, 'Mango', null, false],
            ],
        ];

        $asc = array_column($this->get_state('quiz_livequizmonitor-fixture', 'asc')->students, 'userid');
        $this->assertSame([$bert, $carl, $anna], $asc);
    }

    /**
     * The highest severity over all components wins.
     */
    public function test_highlights(): void {
        $this->create_quiz_with_students();
        [$anna, $bert, $carl] = array_map(static fn($student): int => (int) $student->id, $this->students);
        extension_callbacks::$config[self::FIRST] = [
            'highlights' => [[$anna, 'info']],
        ];
        extension_callbacks::$config[self::SECOND] = [
            'highlights' => [[$anna, 'danger'], [$carl, 'warning']],
        ];

        $rows = $this->rows_by_userid($this->get_state());

        $this->assertSame('danger', $rows[$anna]->highlight);
        $this->assertSame('', $rows[$bert]->highlight);
        $this->assertSame('warning', $rows[$carl]->highlight);
    }

    /**
     * Actions are exported per student in callback order; invalid ones are dropped.
     */
    public function test_actions(): void {
        $this->create_quiz_with_students();
        [$anna, $bert] = [(int) $this->students[0]->id, (int) $this->students[1]->id];
        $outsider = $this->getDataGenerator()->create_user();
        extension_callbacks::$config[self::FIRST] = [
            'actions' => [
                [$anna, 'First', '/user/profile.php', true, true],
                [$anna, '  ', '/user/profile.php', false, false],
                [(int) $outsider->id, 'Outsider', '/user/profile.php', false, false],
            ],
        ];
        extension_callbacks::$config[self::SECOND] = [
            'actions' => [[$anna, 'Second', '/user/view.php', false, false]],
        ];

        $rows = $this->rows_by_userid($this->get_state());
        // Only the empty label triggers debugging, the outsider is ignored silently.
        $this->assertDebuggingCalledCount(1);

        $this->assertSame([
            [
                'label' => 'First',
                'url' => (new \moodle_url('/user/profile.php', ['id' => $anna]))->out(false),
                'iconkey' => 'i/info',
                'iconcomponent' => 'moodle',
                'newtab' => true,
            ],
            [
                'label' => 'Second',
                'url' => (new \moodle_url('/user/view.php', ['id' => $anna]))->out(false),
                'iconkey' => '',
                'iconcomponent' => '',
                'newtab' => false,
            ],
        ], $rows[$anna]->extensionactions);
        $this->assertSame([], $rows[$bert]->extensionactions);
    }

    /**
     * Declare the fixture filters: "position" and "last" in the first component, "parity" in the second.
     */
    private function declare_fixture_filters(): void {
        extension_callbacks::$config[self::FIRST]['filters'] = [
            [self::FIRST, 'position', 'Position'],
            [self::FIRST, 'last', 'Last'],
        ];
        extension_callbacks::$config[self::FIRST]['options'] = [
            [self::FIRST, 'position', 'odd', 'Odd', true],
            [self::FIRST, 'position', 'none', 'None', false],
            [self::FIRST, 'last', 'last', 'Last student', false],
        ];
        extension_callbacks::$config[self::SECOND]['filters'] = [[self::SECOND, 'parity', 'Parity']];
        extension_callbacks::$config[self::SECOND]['options'] = [[self::SECOND, 'parity', 'even', 'Even', false]];
    }

    /**
     * The declaration hook runs once per state build and callback, before extend_rows, with the quiz.
     */
    public function test_filters_declared_once_per_state(): void {
        $this->create_quiz_with_students();

        $this->get_state();

        $calls = extension_callbacks::$calls[declare_filters::class];
        $this->assertSame([self::FIRST, self::SECOND], array_column($calls, 'component'));
        $this->assertSame([(int) $this->quiz->id, (int) $this->quiz->id], array_column($calls, 'quizid'));
        $this->assertSame(1, $this->count_calls(self::FIRST));
    }

    /**
     * extend_rows reports the declared filters, and none without a declaration.
     */
    public function test_has_filter(): void {
        $this->create_quiz_with_students();
        $this->assertFalse($this->create_hook()->has_filter(self::FIRST, 'position'));

        $filters = new declare_filters($this->course, $this->cm, $this->quiz);
        $filters->add_filter(self::FIRST, 'position', 'Position');
        $hook = new extend_rows($this->course, $this->cm, $this->quiz, 0, [], $filters);

        $this->assertTrue($hook->has_filter(self::FIRST, 'position'));
        $this->assertFalse($hook->has_filter(self::FIRST, 'other'));
        $this->assertFalse($hook->has_filter(self::SECOND, 'position'));
    }

    /**
     * Matches are stored per row, and each option counts its own matches (FR-013).
     */
    public function test_filter_matches_and_counts(): void {
        $this->create_quiz_with_students();
        [$anna, $bert, $carl] = array_map(static fn($student): int => (int) $student->id, $this->students);
        $this->declare_fixture_filters();
        extension_callbacks::$config[self::SECOND]['matches'] = [[self::SECOND, 'parity', 'even', $bert]];
        extension_callbacks::$config[self::FIRST]['matches'] = [
            [self::FIRST, 'position', 'odd', $carl],
            [self::FIRST, 'position', 'odd', $anna],
            [self::FIRST, 'last', 'last', $carl],
        ];

        $state = $this->get_state();
        $rows = $this->rows_by_userid($state);

        $this->assertSame([['filter' => 'quiz_livequizmonitor-position', 'options' => ['odd']]], $rows[$anna]->filtermatches);
        $this->assertSame([['filter' => 'local_fixturetwo-parity', 'options' => ['even']]], $rows[$bert]->filtermatches);
        $this->assertSame([
            ['filter' => 'quiz_livequizmonitor-position', 'options' => ['odd']],
            ['filter' => 'quiz_livequizmonitor-last', 'options' => ['last']],
        ], $rows[$carl]->filtermatches);
        $this->assertSame([
            [
                'id' => 'quiz_livequizmonitor-position',
                'label' => 'Position',
                'options' => [
                    ['id' => 'odd', 'label' => 'Odd', 'iconkey' => 'i/warning', 'iconcomponent' => 'moodle', 'count' => 2],
                    ['id' => 'none', 'label' => 'None', 'iconkey' => '', 'iconcomponent' => '', 'count' => 0],
                ],
            ],
            [
                'id' => 'quiz_livequizmonitor-last',
                'label' => 'Last',
                'options' => [
                    ['id' => 'last', 'label' => 'Last student', 'iconkey' => '', 'iconcomponent' => '', 'count' => 1],
                ],
            ],
            [
                'id' => 'local_fixturetwo-parity',
                'label' => 'Parity',
                'options' => [
                    ['id' => 'even', 'label' => 'Even', 'iconkey' => '', 'iconcomponent' => '', 'count' => 1],
                ],
            ],
        ], $state->filters);
    }

    /**
     * A plugin may match filters of other plugins; a student may match several options, also of one filter.
     */
    public function test_filter_matches_in_declaration_order(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        $this->declare_fixture_filters();
        extension_callbacks::$config[self::SECOND]['matches'] = [
            [self::SECOND, 'parity', 'even', $anna],
            [self::FIRST, 'last', 'last', $anna],
            [self::FIRST, 'position', 'none', $anna],
            [self::FIRST, 'position', 'odd', $anna],
        ];

        $rows = $this->rows_by_userid($this->get_state());

        $this->assertSame([
            ['filter' => 'quiz_livequizmonitor-position', 'options' => ['odd', 'none']],
            ['filter' => 'quiz_livequizmonitor-last', 'options' => ['last']],
            ['filter' => 'local_fixturetwo-parity', 'options' => ['even']],
        ], $rows[$anna]->filtermatches);
    }

    /**
     * Matches for users not shown and duplicate matches are ignored silently; a match for an option
     * that is not declared is ignored with debugging, because options often come from data.
     */
    public function test_ignored_filter_matches(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        $outsider = (int) $this->getDataGenerator()->create_user()->id;
        $this->declare_fixture_filters();
        extension_callbacks::$config[self::FIRST]['matches'] = [
            [self::FIRST, 'position', 'odd', $outsider],
            [self::FIRST, 'position', 'unknown', $outsider],
            [self::FIRST, 'position', 'odd', $anna],
            [self::FIRST, 'position', 'odd', $anna],
            [self::FIRST, 'position', 'unknown', $anna],
        ];

        $state = $this->get_state();
        $this->assertDebuggingCalled(
            "Live quiz monitor filter 'quiz_livequizmonitor-position' has no option 'unknown', the match is ignored"
        );

        $this->assertSame(
            [['filter' => 'quiz_livequizmonitor-position', 'options' => ['odd']]],
            $this->rows_by_userid($state)[$anna]->filtermatches
        );
        $this->assertSame(1, $state->filters[0]['options'][0]['count']);
        $this->assertCount(2, $state->filters[0]['options']);
    }

    /**
     * A match for a filter that is not declared for this quiz reaches the monitor as an exception.
     */
    public function test_undeclared_filter_match_reaches_monitor(): void {
        $this->create_quiz_with_students();
        extension_callbacks::$config[self::FIRST]['matches'] = [[self::FIRST, 'position', 'odd', (int) $this->students[0]->id]];

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage("Live quiz monitor filter 'quiz_livequizmonitor-position' is not declared");
        $this->get_state();
    }

    /**
     * Every state build uses the current data: matches, counts and declarations can change.
     */
    public function test_filters_follow_changed_data(): void {
        $this->create_quiz_with_students();
        [$anna, $bert] = [(int) $this->students[0]->id, (int) $this->students[1]->id];
        $this->declare_fixture_filters();
        extension_callbacks::$config[self::FIRST]['matches'] = [[self::FIRST, 'position', 'odd', $anna]];

        $first = $this->get_state();
        $this->assertSame(1, $first->filters[0]['options'][0]['count']);

        // The data changes: Bert matches too, "none" is no longer declared, and "last" has no options.
        extension_callbacks::$config[self::FIRST]['options'] = [[self::FIRST, 'position', 'odd', 'Odd', true]];
        extension_callbacks::$config[self::FIRST]['matches'][] = [self::FIRST, 'position', 'odd', $bert];
        $second = $this->get_state();

        $rows = $this->rows_by_userid($second);
        $this->assertSame([['filter' => 'quiz_livequizmonitor-position', 'options' => ['odd']]], $rows[$bert]->filtermatches);
        $this->assertSame(2, $second->filters[0]['options'][0]['count']);
        $this->assertSame(['odd'], array_column($second->filters[0]['options'], 'id'));
        $this->assertSame(['quiz_livequizmonitor-position', 'local_fixturetwo-parity'], array_column($second->filters, 'id'));
    }

    /**
     * Without the extension hooks, the filter fields are empty.
     */
    public function test_filter_fields_without_extensions(): void {
        $this->create_quiz_with_students();
        $this->declare_fixture_filters();

        $state = monitor_manager::get_state($this->course, $this->cm, $this->quiz, 0, 'status', 'asc', false);

        $this->assertSame([], $state->filters);
        foreach ($state->students as $row) {
            $this->assertSame([], $row->filtermatches);
        }
        $this->assertSame([], extension_callbacks::$calls);
    }

    /**
     * The visible text of extension cells is added to the search text, not markup or sort values (FR-020, FR-021).
     */
    public function test_searchtext_contains_extension_cell_text(): void {
        $this->create_quiz_with_students();
        [$anna, $bert] = [(int) $this->students[0]->id, (int) $this->students[1]->id];
        $before = $this->rows_by_userid($this->get_state());
        extension_callbacks::$config[self::FIRST] = [
            'columns' => [
                ['quiz_livequizmonitor', 'device', 'Device', true],
                ['quiz_livequizmonitor', 'room', 'Room', false],
            ],
            'values' => [
                ['quiz_livequizmonitor', 'device', $anna, '<b>Lab-PC-17</b>', 424242, true],
                ['quiz_livequizmonitor', 'room', $anna, 'Room B', null, false],
                ['quiz_livequizmonitor', 'room', $bert, '', null, false],
            ],
        ];

        $rows = $this->rows_by_userid($this->get_state());

        $this->assertSame($before[$anna]->searchtext . ' lab-pc-17 room b', $rows[$anna]->searchtext);
        $this->assertStringNotContainsString('<b>', $rows[$anna]->searchtext);
        $this->assertStringNotContainsString('424242', $rows[$anna]->searchtext);
        // An empty cell adds nothing.
        $this->assertSame($before[$bert]->searchtext, $rows[$bert]->searchtext);
    }

    /**
     * Callbacks without values leave the search text unchanged; changed values replace the old ones (FR-023).
     */
    public function test_searchtext_follows_extension_values(): void {
        $this->create_quiz_with_students();
        $anna = (int) $this->students[0]->id;
        $this->use_hook_files([]);
        $plain = $this->rows_by_userid($this->get_state())[$anna]->searchtext;
        $this->use_hook_files([self::FIRST => __DIR__ . '/../fixtures/extension_hooks.php']);
        $this->assertSame($plain, $this->rows_by_userid($this->get_state())[$anna]->searchtext);

        extension_callbacks::$config[self::FIRST] = [
            'columns' => [['quiz_livequizmonitor', 'device', 'Device', false]],
            'values' => [['quiz_livequizmonitor', 'device', $anna, 'Lab-PC-17', null, false]],
        ];
        $this->assertSame($plain . ' lab-pc-17', $this->rows_by_userid($this->get_state())[$anna]->searchtext);

        extension_callbacks::$config[self::FIRST]['values'] = [['quiz_livequizmonitor', 'device', $anna, 'Lab-PC-18', null, false]];
        $searchtext = $this->rows_by_userid($this->get_state())[$anna]->searchtext;
        $this->assertStringContainsString('lab-pc-18', $searchtext);
        $this->assertStringNotContainsString('lab-pc-17', $searchtext);
    }
}
