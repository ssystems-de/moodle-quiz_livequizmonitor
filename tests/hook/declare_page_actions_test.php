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
 * Unit tests for the declare_page_actions hook of the live quiz monitor.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 Dennis Pfahl, ssystems GmbH <dpfahl@ssystems.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\hook;

use advanced_testcase;
use core\output\pix_icon;
use moodle_url;
use quiz_livequizmonitor\output\monitor_report;

/**
 * Tests for declaring actions for all students.
 *
 * @covers \quiz_livequizmonitor\hook\declare_page_actions
 */
final class declare_page_actions_test extends advanced_testcase {
    /**
     * Create the hook for a new quiz.
     *
     * @param int $groupid Active group id of the monitor.
     * @return declare_page_actions
     */
    private function create_hook(int $groupid = 0): declare_page_actions {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        // The hook only needs the course module id of the state; course and quiz are loaded from it.
        return new declare_page_actions(new monitor_report((object) ['cmid' => (int) $quiz->cmid], $groupid));
    }

    /**
     * The hook hands out the monitored quiz and the active group.
     */
    public function test_monitor_data(): void {
        $hook = $this->create_hook(42);

        $this->assertSame((int) $hook->get_cm()->instance, (int) $hook->get_quiz()->id);
        $this->assertSame((int) $hook->get_cm()->course, (int) $hook->get_course()->id);
        $this->assertSame((int) $hook->get_cm()->id, (int) $hook->get_context()->instanceid);
        $this->assertSame(42, $hook->get_groupid());
    }

    /**
     * Actions are kept in declaration order, with or without icon and new tab. Two plugins may use the same name.
     */
    public function test_actions_in_declaration_order(): void {
        $hook = $this->create_hook();
        $this->assertSame([], $hook->get_actions());

        $url = new moodle_url('/local/fixturetwo/lock.php', ['cmid' => 7, 'groupid' => 3]);
        $hook->add_action('local_fixturetwo', 'lock', 'Lock all devices', $url, new pix_icon('i/lock', '', 'moodle'));
        $hook->add_action('quiz_livequizmonitor', 'message', 'Message all', new moodle_url('/message.php'));
        $hook->add_action('quiz_livequizmonitor', 'lock', 'Lock all', new moodle_url('/lock.php'), newtab: true);

        $this->assertSame([
            [
                'id' => 'local_fixturetwo-lock',
                'label' => 'Lock all devices',
                'url' => $url->out(false),
                'iconkey' => 'i/lock',
                'iconcomponent' => 'moodle',
                'newtab' => false,
            ],
            [
                'id' => 'quiz_livequizmonitor-message',
                'label' => 'Message all',
                'url' => (new moodle_url('/message.php'))->out(false),
                'iconkey' => '',
                'iconcomponent' => '',
                'newtab' => false,
            ],
            [
                'id' => 'quiz_livequizmonitor-lock',
                'label' => 'Lock all',
                'url' => (new moodle_url('/lock.php'))->out(false),
                'iconkey' => '',
                'iconcomponent' => '',
                'newtab' => true,
            ],
        ], $hook->get_actions());
    }

    /**
     * An empty label shows the name instead, with a debugging message, so the action does not disappear.
     */
    public function test_empty_label_shows_the_name(): void {
        $hook = $this->create_hook();

        $hook->add_action('quiz_livequizmonitor', 'message', ' ', new moodle_url('/message.php'));

        $this->assertDebuggingCalled(
            "Live quiz monitor page action 'quiz_livequizmonitor-message' has no label, its name is shown instead"
        );
        $this->assertSame('message', $hook->get_actions()[0]['label']);
    }

    /**
     * Programming errors that do not depend on data.
     *
     * @return array[] Case => [list of [component, name] to declare, expected message].
     */
    public static function programming_error_provider(): array {
        return [
            'invalid component' => [
                [['Local_Bad', 'message']],
                "Invalid component 'Local_Bad' for a live quiz monitor page action",
            ],
            'name with a dash' => [
                [['quiz_livequizmonitor', 'message-all']],
                "Invalid name 'message-all' for a live quiz monitor page action, use letters and digits only",
            ],
            'empty name' => [
                [['quiz_livequizmonitor', '']],
                "Invalid name '' for a live quiz monitor page action",
            ],
            'duplicate action' => [
                [['quiz_livequizmonitor', 'message'], ['quiz_livequizmonitor', 'message']],
                "Live quiz monitor page action 'quiz_livequizmonitor-message' is already declared",
            ],
        ];
    }

    /**
     * Programming errors throw a coding_exception.
     *
     * @dataProvider programming_error_provider
     * @param array[] $actions List of [component, name] to declare.
     * @param string $message Expected part of the exception message.
     */
    public function test_programming_errors_throw(array $actions, string $message): void {
        $hook = $this->create_hook();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        foreach ($actions as [$component, $name]) {
            $hook->add_action($component, $name, 'Label', new moodle_url('/message.php'));
        }
    }
}
