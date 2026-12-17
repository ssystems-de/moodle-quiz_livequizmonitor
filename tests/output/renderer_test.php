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
 * Unit tests for the live quiz monitor renderer.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\output;

use advanced_testcase;
use quiz_livequizmonitor\external\get_monitor_state;
use quiz_livequizmonitor\hook\before_monitor_page_render;
use quiz_livequizmonitor\hook\declare_page_actions;
use quiz_livequizmonitor\local\manager\monitor_manager;
use quiz_livequizmonitor\tests\extension_callbacks;

/**
 * Tests that the monitor page is rendered through the (theme overridable) plugin renderer.
 *
 * @covers \quiz_livequizmonitor\output\renderer
 */
final class renderer_test extends advanced_testcase {
    /**
     * Create a quiz with one enrolled student and return its monitor report.
     *
     * @return array{0: monitor_report, 1: int} The report and the course module id.
     */
    private function create_report(): array {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quizgenerator = $generator->get_plugin_generator('mod_quiz');
        $questiongenerator = $generator->get_plugin_generator('core_question');

        $quiz = $quizgenerator->create_instance(['course' => $course->id, 'name' => 'Renderer quiz']);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $cat = $questiongenerator->create_question_category(['contextid' => $context->id]);
        $question = $questiongenerator->create_question('shortanswer', null, ['category' => $cat->id]);
        quiz_add_quiz_question($question->id, $quiz);
        $generator->create_and_enrol($course, 'student');

        $this->setAdminUser();
        $PAGE->set_context($context);
        $PAGE->set_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'livequizmonitor']);

        return [new monitor_report(monitor_manager::get_state($course, $cm, $quiz, 0), 0, ''), (int) $cm->id];
    }

    /**
     * Without a theme override, the plugin renderer renders the monitor page template.
     */
    public function test_default_renderer_renders_monitor_page(): void {
        global $PAGE;
        $this->resetAfterTest();

        [$report, $cmid] = $this->create_report();
        $renderer = $PAGE->get_renderer('quiz_livequizmonitor');
        $html = $renderer->render($report);

        $this->assertSame(renderer::class, get_class($renderer));
        $this->assertStringContainsString('data-region="live-quiz-monitor"', $html);
        $this->assertStringContainsString('data-cmid="' . $cmid . '"', $html);
        $this->assertStringContainsString('Renderer quiz', $html);
    }

    /**
     * A theme renderer overriding render_monitor_report() is used instead of the plugin renderer.
     *
     * The fixture declares a renderer in the theme_boost namespace, so it must not leak into other tests.
     *
     * @runInSeparateProcess
     */
    public function test_theme_override_is_used(): void {
        global $PAGE;
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/theme_override_renderer.php');

        [$report] = $this->create_report();
        $renderer = $PAGE->get_renderer('quiz_livequizmonitor');

        $this->assertInstanceOf(\theme_boost\output\quiz_livequizmonitor_renderer::class, $renderer);
        $this->assertSame(\theme_boost\output\quiz_livequizmonitor_renderer::MARKER, $renderer->render($report));
    }

    /**
     * The page hook is dispatched once and gets the page data, including the state the page is rendered from.
     */
    public function test_page_hook_is_dispatched_once(): void {
        global $PAGE;
        $this->resetAfterTest();
        extension_callbacks::reset();
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
        ]));

        [$report, $cmid] = $this->create_report();
        $received = [];
        extension_callbacks::$pagecallback = static function (before_monitor_page_render $hook) use (&$received): void {
            $received = [
                'cmid' => $hook->get_cm()->id,
                'quizid' => (int) $hook->get_quiz()->id,
                'groupid' => $hook->get_groupid(),
                'page' => $hook->get_page(),
                'state' => $hook->get_state(),
            ];
        };

        $html = $PAGE->get_renderer('quiz_livequizmonitor')->render($report);

        $this->assertCount(1, extension_callbacks::$calls[before_monitor_page_render::class]);
        $this->assertEquals($cmid, $received['cmid']);
        $this->assertSame((int) $report->get_state()->quizid, $received['quizid']);
        $this->assertSame(0, $received['groupid']);
        $this->assertSame($PAGE, $received['page']);
        $this->assertSame($report->get_state(), $received['state']);
        $this->assertStringContainsString('Renderer quiz', $html);
    }

    /**
     * Exceptions thrown by a page callback are not caught, as with any other Moodle hook.
     */
    public function test_failing_page_hook_exception_is_not_caught(): void {
        global $PAGE;
        $this->resetAfterTest();
        extension_callbacks::reset();
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
        ]));

        [$report] = $this->create_report();
        extension_callbacks::$pagecallback = static function (): void {
            throw new \coding_exception('Broken plugin');
        };

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Broken plugin');
        $PAGE->get_renderer('quiz_livequizmonitor')->render($report);
    }

    /**
     * Page actions are declared once per page, and never for the state or the web service used by the polls.
     */
    public function test_page_actions_are_declared_once_per_page(): void {
        global $PAGE;
        $this->resetAfterTest();
        extension_callbacks::reset();
        extension_callbacks::$config['quiz_livequizmonitor']['pageactions'] = [
            ['quiz_livequizmonitor', 'message', 'Message all', '/message/index.php', false],
        ];
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
        ]));

        // Creating the report builds the monitor state.
        [$report, $cmid] = $this->create_report();
        get_monitor_state::execute($cmid, 0);
        $this->assertArrayNotHasKey(declare_page_actions::class, extension_callbacks::$calls);

        $renderer = $PAGE->get_renderer('quiz_livequizmonitor');
        $html = $renderer->render($report);
        $this->assertStringContainsString('data-page-action="quiz_livequizmonitor-message"', $html);
        $expected = [['component' => 'quiz_livequizmonitor', 'groupid' => 0]];
        $this->assertSame($expected, extension_callbacks::$calls[declare_page_actions::class]);

        // Rendering the same page again keeps the actions, without asking the plugins again.
        $this->assertStringContainsString('data-page-action="quiz_livequizmonitor-message"', $renderer->render($report));
        $this->assertSame($expected, extension_callbacks::$calls[declare_page_actions::class]);
    }

    /**
     * Programming errors in a page action callback reach the page, as with the other hooks.
     */
    public function test_failing_page_action_exception_is_not_caught(): void {
        global $PAGE;
        $this->resetAfterTest();
        extension_callbacks::reset();
        extension_callbacks::$config['quiz_livequizmonitor']['pageactions'] = [
            ['quiz_livequizmonitor', 'bad-name', 'Message all', '/message/index.php', false],
        ];
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
        ]));
        [$report] = $this->create_report();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage("Invalid name 'bad-name' for a live quiz monitor page action");
        $PAGE->get_renderer('quiz_livequizmonitor')->render($report);
    }
}
