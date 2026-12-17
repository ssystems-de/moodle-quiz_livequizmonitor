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
 * Unit tests for the monitor_report renderable.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\output;

use advanced_testcase;
use mod_quiz\quiz_attempt;
use quiz_livequizmonitor\local\manager\monitor_manager;
use quiz_livequizmonitor\tests\extension_callbacks;
use stdClass;

/**
 * Tests for the template context exported by monitor_report.
 *
 * @covers \quiz_livequizmonitor\output\monitor_report
 */
final class monitor_report_test extends advanced_testcase {
    /**
     * Create a course quiz with one short-answer question.
     *
     * @param stdClass $course Course record.
     * @return array{0: stdClass, 1: stdClass, 2: \mod_quiz_generator}
     */
    private function create_quiz_with_question(stdClass $course): array {
        $generator = $this->getDataGenerator();
        $quizgenerator = $generator->get_plugin_generator('mod_quiz');
        $questiongenerator = $generator->get_plugin_generator('core_question');

        $quiz = $quizgenerator->create_instance([
            'course' => $course->id,
            'grade' => 100,
            'sumgrades' => 1,
        ]);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);

        $cat = $questiongenerator->create_question_category(['contextid' => \context_module::instance($cm->id)->id]);
        $question = $questiongenerator->create_question('shortanswer', null, [
            'category' => $cat->id,
            'answer' => ['frog', '*'],
            'fraction' => [1, 0],
        ]);
        quiz_add_quiz_question($question->id, $quiz);

        return [$quiz, $cm, $quizgenerator];
    }

    /**
     * Create a quiz attempt for a user and set its state.
     *
     * @param \mod_quiz_generator $quizgenerator Quiz generator.
     * @param int $quizid Quiz id.
     * @param int $userid User id.
     * @param string $state Attempt state.
     */
    private function create_quiz_attempt($quizgenerator, int $quizid, int $userid, string $state): void {
        global $DB;

        $this->setUser($userid);
        $attempt = $quizgenerator->create_attempt($quizid, $userid);
        if ($attempt->state !== $state) {
            $attempt->state = $state;
            if (in_array($state, monitor_manager::completed_attempt_states(), true)) {
                $attempt->timefinish = time();
            }
            $DB->update_record('quiz_attempts', $attempt);
        }
    }

    /**
     * Build the monitor state of a quiz with a not started, an in progress and a finished student.
     *
     * @return stdClass Monitor state from monitor_manager::get_state().
     */
    private function get_state_with_students(): stdClass {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        [$quiz, $cm, $quizgenerator] = $this->create_quiz_with_question($course);

        $generator->create_and_enrol($course, 'student', ['firstname' => 'Clara', 'lastname' => 'Notstarted']);
        $inprogress = $generator->create_and_enrol($course, 'student', ['firstname' => 'Bert', 'lastname' => 'Inprogress']);
        $finished = $generator->create_and_enrol($course, 'student', ['firstname' => 'Anna', 'lastname' => 'Finished']);

        $this->create_quiz_attempt($quizgenerator, $quiz->id, $inprogress->id, quiz_attempt::IN_PROGRESS);
        $this->create_quiz_attempt($quizgenerator, $quiz->id, $finished->id, quiz_attempt::FINISHED);

        $this->setAdminUser();
        // No hook callbacks of other installed plugins, so the tests control all extension data.
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([]));
        return monitor_manager::get_state($course, $cm, $quiz, 0);
    }

    /**
     * Export the template context of a monitor report.
     *
     * @param stdClass $state Monitor state.
     * @param int $groupid Active group id.
     * @param string $groupmenu Group menu HTML.
     * @return array Template context.
     */
    private function export(stdClass $state, int $groupid = 0, string $groupmenu = ''): array {
        global $PAGE;

        $report = new monitor_report($state, $groupid, $groupmenu);
        return $report->export_for_template($PAGE->get_renderer('quiz_livequizmonitor'));
    }

    /**
     * Find the exported student entry by full name.
     *
     * @param array $context Template context.
     * @param string $fullname Student full name.
     * @return array Student entry.
     */
    private function find_student(array $context, string $fullname): array {
        foreach ($context['students'] as $student) {
            if ($student['fullname'] === $fullname) {
                return $student;
            }
        }
        $this->fail("Student {$fullname} not exported");
    }

    /**
     * Students, per-row data and filter counts are exported.
     */
    public function test_export_with_students(): void {
        $this->resetAfterTest();

        $state = $this->get_state_with_students();
        $context = $this->export($state);

        $keys = ['quizname', 'students', 'summary', 'columns', 'tableheaders', 'filter', 'hiddencolumnsjson', 'canextend'];
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $context);
        }
        $this->assertTrue($context['hasstudents']);
        $this->assertCount(3, $context['students']);
        foreach ($context['students'] as $student) {
            $this->assertSame($state->cmid, $student['cmid']);
            $this->assertSame($state->courseid, $student['courseid']);
            foreach (['extendactionenabled', 'canviewattempts', 'notelabel'] as $key) {
                $this->assertArrayHasKey($key, $student);
            }
        }

        // The status chips show the total and the summary counts.
        $chips = array_column($context['filter']['chips'], 'count', 'status');
        $this->assertSame($state->totalstudents, $chips['all']);
        foreach (['notstarted', 'idle', 'inprogress', 'completed'] as $status) {
            $this->assertSame($state->summary->$status->count, $chips[$status]);
        }
        $this->assertSame(1, $chips['notstarted']);
        $this->assertSame(1, $chips['inprogress']);
        $this->assertSame(1, $chips['completed']);
    }

    /**
     * An empty cohort exports no students and hides the email column.
     */
    public function test_export_without_students(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        [$quiz, $cm] = $this->create_quiz_with_question($course);
        $this->setAdminUser();

        $context = $this->export(monitor_manager::get_state($course, $cm, $quiz, 0));

        $this->assertSame([], $context['students']);
        $this->assertFalse($context['hasstudents']);
        $this->assertFalse($context['showemailcolumn']);
    }

    /**
     * The extend action is only enabled with the capability and for in progress or idle students.
     */
    public function test_export_without_extend_capability(): void {
        $this->resetAfterTest();

        $state = $this->get_state_with_students();

        $state->canextend = false;
        $context = $this->export($state);
        $this->assertFalse($context['canextend']);
        foreach ($context['students'] as $student) {
            $this->assertFalse($student['extendactionenabled']);
        }

        $state->canextend = true;
        $context = $this->export($state);
        $this->assertTrue($this->find_student($context, 'Bert Inprogress')['extendactionenabled']);
        $this->assertFalse($this->find_student($context, 'Anna Finished')['extendactionenabled']);
        $this->assertFalse($this->find_student($context, 'Clara Notstarted')['extendactionenabled']);
    }

    /**
     * Group id and group menu are passed through unchanged.
     */
    public function test_export_passes_group_and_menu(): void {
        $this->resetAfterTest();

        $groupmenu = '<div class="groupmenu">x</div>';
        $context = $this->export($this->get_state_with_students(), 42, $groupmenu);

        $this->assertSame(42, $context['groupid']);
        $this->assertSame($groupmenu, $context['filter']['groupmenu']);
    }

    /**
     * Only the sorted column is marked active, with the sort direction.
     */
    public function test_export_sort_metadata(): void {
        $this->resetAfterTest();

        $state = $this->get_state_with_students();
        $state->sortcolumn = 'fullname';
        $state->sortdirection = 'desc';
        $context = $this->export($state);

        $columns = array_column($context['columns'], null, 'id');
        $active = array_filter($context['columns'], fn(array $column): bool => !empty($column['active']));
        $this->assertCount(1, $active);
        $this->assertSame('student', reset($active)['id']);
        $this->assertSame(get_string('desc'), $columns['student']['sortlabel']);
        $this->assertSame('fa-arrow-down-short-wide', $columns['student']['sorticon']);
        $this->assertFalse($columns['actions']['sortable']);
    }

    /**
     * Extension columns go before actions; every row gets one cell per extension column.
     */
    public function test_export_extension_columns_cells_and_actions(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $state->extensioncolumns = [
            ['id' => 'local_sebstatus-battery', 'label' => 'Battery', 'defaulthidden' => false],
            ['id' => 'local_sebstatus-wifi', 'label' => 'Wi-Fi', 'defaulthidden' => true],
        ];
        $first = $state->students[0];
        $first->extensioncells = [
            ['column' => 'local_sebstatus-wifi', 'display' => 'weak', 'sortvalue' => 'weak', 'sortnumeric' => false],
        ];
        $first->highlight = 'danger';
        $first->extensionactions = [
            ['label' => 'Log', 'url' => 'https://example.com', 'iconkey' => '', 'iconcomponent' => '', 'newtab' => false],
        ];

        $context = $this->export($state);

        $ids = array_column($context['columns'], 'id');
        $this->assertSame(['local_sebstatus-battery', 'local_sebstatus-wifi', 'actions'], array_slice($ids, -3));
        $battery = $context['columns'][count($ids) - 3];
        $this->assertTrue($battery['sortable']);
        $this->assertFalse($battery['locked']);
        $this->assertSame('local_sebstatus-battery', $battery['sortcolumn']);
        $this->assertSame('Battery', $battery['label']);

        $student = $context['students'][0];
        $this->assertSame([
            ['column' => 'local_sebstatus-battery', 'display' => ''],
            ['column' => 'local_sebstatus-wifi', 'display' => 'weak'],
        ], $student['extensioncells']);
        $this->assertSame('danger', $student['highlight']);
        $this->assertTrue($student['hasextensionactions']);
        $this->assertFalse($context['students'][1]['hasextensionactions']);
        $this->assertCount(2, $context['students'][1]['extensioncells']);

        $this->assertContains('local_sebstatus-wifi', json_decode($context['hiddencolumnsjson']));
        $this->assertNotContains('local_sebstatus-battery', json_decode($context['hiddencolumnsjson']));
    }

    /**
     * Each filter of other plugins is exported as a toolbar group, with "All" first and selected.
     */
    public function test_export_filter_groups(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $this->assertSame([], $this->export($state)['filter']['filtergroups']);

        $state->filters = [
            [
                'id' => 'local_sebstatus-battery',
                'label' => 'Battery',
                'options' => [
                    ['id' => 'low', 'label' => 'Low', 'iconkey' => 'i/warning', 'iconcomponent' => 'moodle', 'count' => 2],
                ],
            ],
        ];
        $context = $this->export($state);

        $this->assertSame([
            [
                'id' => 'local_sebstatus-battery',
                'label' => 'Battery',
                'labelsep' => get_string('labelsep', 'langconfig'),
                'alllabel' => get_string('filter:all', 'quiz_livequizmonitor'),
                'allcount' => $state->totalstudents,
                'options' => [
                    ['filter' => 'local_sebstatus-battery', 'id' => 'low', 'label' => 'Low', 'iconkey' => 'i/warning',
                        'iconcomponent' => 'moodle', 'count' => 2],
                ],
            ],
        ], $context['filter']['filtergroups']);

        // The group is rendered after the overrides group, with "All" first and pressed.
        global $PAGE;
        $html = $PAGE->get_renderer('quiz_livequizmonitor')->render_from_template(
            'quiz_livequizmonitor/filter_toolbar',
            $context
        );
        $this->assertStringContainsString('data-filter-group="local_sebstatus-battery"', $html);
        $this->assertGreaterThan(
            strpos($html, 'data-filter-group="overrides"'),
            strpos($html, 'data-filter-group="local_sebstatus-battery"')
        );
        $all = strpos($html, 'data-option=""');
        $low = strpos($html, 'data-option="low"');
        $this->assertNotFalse($all);
        $this->assertGreaterThan($all, $low);
        $this->assertMatchesRegularExpression(
            '/data-filter="local_sebstatus-battery"\s+data-option=""\s+aria-pressed="true"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/data-filter="local_sebstatus-battery"\s+data-option="low"\s+aria-pressed="false"/',
            $html
        );
    }

    /**
     * The search field is labelled "Search", because it finds more than names.
     */
    public function test_search_label(): void {
        $this->resetAfterTest();
        $context = $this->export($this->get_state_with_students());

        global $PAGE;
        $html = $PAGE->get_renderer('quiz_livequizmonitor')->render_from_template(
            'quiz_livequizmonitor/filter_toolbar',
            $context
        );
        $this->assertSame(get_string('filter:searchlabel', 'quiz_livequizmonitor'), $context['filter']['searchlabel']);
        $this->assertMatchesRegularExpression(
            '/id="livequizmonitor-filter-group-search-label">\s*' . preg_quote($context['filter']['searchlabel'], '/') . '/',
            $html
        );
    }

    /**
     * Let two test plugins declare page actions from now on.
     *
     * Call it after the monitor state was built, so that only the page gets the actions.
     *
     * @param array[] $first Page actions of the first plugin, see extension_callbacks.
     * @param array[] $second Page actions of the second plugin.
     * @param string $capability Capability the user needs for the actions of the first plugin.
     */
    private function use_page_actions(array $first, array $second = [], string $capability = ''): void {
        extension_callbacks::reset();
        extension_callbacks::$config = [
            'quiz_livequizmonitor' => ['pageactions' => $first, 'pageactionscapability' => $capability],
            'local_fixturetwo' => ['pageactions' => $second],
        ];
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'quiz_livequizmonitor' => __DIR__ . '/../fixtures/extension_hooks.php',
            'local_fixturetwo' => __DIR__ . '/../fixtures/extension_hooks_second.php',
        ]));
    }

    /**
     * Render the monitor page and cut out the button container of the header.
     *
     * @param array $context Template context.
     * @return string HTML from the start of the container up to the content below the header.
     */
    private function render_header_actions(array $context): string {
        global $PAGE;

        $html = $PAGE->get_renderer('quiz_livequizmonitor')->render_from_template('quiz_livequizmonitor/monitor_page', $context);
        $start = strpos($html, '<div class="livequizmonitor-header-actions');
        $end = strpos($html, 'data-region="empty-cohort"');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        return substr($html, $start, $end - $start);
    }

    /**
     * Without page actions the header is the same as without the hook.
     */
    public function test_header_without_page_actions(): void {
        $this->resetAfterTest();

        $context = $this->export($this->get_state_with_students());
        $this->assertSame([], $context['pageactions']);
        $this->assertFalse($context['haspageactions']);

        $header = $this->render_header_actions($context);
        $this->assertStringNotContainsString('data-page-action', $header);
        $this->assertStringStartsWith(
            '<div class="livequizmonitor-header-actions d-flex align-items-center gap-2">',
            $header
        );
    }

    /**
     * Page actions of several plugins are shown in order after "Extend time", with the active group in the URL.
     */
    public function test_page_actions_in_header(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $this->use_page_actions(
            [
                ['quiz_livequizmonitor', 'message', 'Message all', '/message/index.php', true],
                ['quiz_livequizmonitor', 'lock', 'Lock all', '/user/index.php', false],
            ],
            [['local_fixturetwo', 'lock', 'Second lock', '/user/index.php', false]],
        );

        $context = $this->export($state, 42);

        $this->assertTrue($context['haspageactions']);
        $ids = ['quiz_livequizmonitor-message', 'quiz_livequizmonitor-lock', 'local_fixturetwo-lock'];
        $this->assertSame($ids, array_column($context['pageactions'], 'id'));
        $url = new \moodle_url('/message/index.php', ['cmid' => $state->cmid, 'groupid' => 42]);
        $this->assertSame($url->out(false), $context['pageactions'][0]['url']);

        // The buttons are between "Extend time" and the stale indicator, in declaration order.
        $header = $this->render_header_actions($context);
        $position = strpos($header, 'data-action="extend-bulk"');
        $this->assertNotFalse($position);
        foreach ($ids as $id) {
            $next = strpos($header, 'data-page-action="' . $id . '"');
            $this->assertGreaterThan($position, $next);
            $position = $next;
        }
        $this->assertGreaterThan($position, strpos($header, 'data-region="stale-indicator"'));

        // They may wrap, and the URL is escaped.
        $this->assertMatchesRegularExpression('/^<div class="livequizmonitor-header-actions [^"]*flex-wrap/', $header);
        $this->assertStringContainsString('href="' . s($url->out(false)) . '"', $header);
    }

    /**
     * A page action is a plain link in the same tab; its icon is decoration, its label is plain text.
     */
    public function test_page_action_markup(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $this->use_page_actions([['quiz_livequizmonitor', 'message', '<b>All</b>', '/message/index.php', true]]);

        $header = $this->render_header_actions($this->export($state));

        $this->assertSame(1, preg_match('/<a [^>]*data-page-action="quiz_livequizmonitor-message".*?<\/a>/s', $header, $matches));
        $link = $matches[0];
        $this->assertStringNotContainsString('target=', $link);
        $this->assertMatchesRegularExpression('/<i [^>]*aria-hidden="true"/', $link);
        $this->assertStringContainsString('&lt;b&gt;All&lt;/b&gt;', $link);
        // Nothing else contributes to the accessible name.
        $this->assertSame('<b>All</b>', trim(html_entity_decode(strip_tags($link))));
        $this->assertDoesNotMatchRegularExpression('/(title|aria-label|alt)="[^"]+"/', $link);
    }

    /**
     * The plugin decides per page action whether it opens in a new tab.
     */
    public function test_page_action_in_new_tab(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $this->use_page_actions([
            ['quiz_livequizmonitor', 'export', 'Export all', '/message/index.php', false, true],
            ['quiz_livequizmonitor', 'message', 'Message all', '/message/index.php', false],
        ]);

        $header = $this->render_header_actions($this->export($state));

        $links = [];
        foreach (['export', 'message'] as $name) {
            $pattern = '/<a [^>]*data-page-action="quiz_livequizmonitor-' . $name . '".*?<\/a>/s';
            $this->assertSame(1, preg_match($pattern, $header, $matches));
            $links[$name] = $matches[0];
        }
        $this->assertStringContainsString('target="_blank"', $links['export']);
        $this->assertStringContainsString('title="' . get_string('opensinnewwindow') . '"', $links['export']);
        $this->assertStringNotContainsString('target=', $links['message']);
        $this->assertStringNotContainsString(get_string('opensinnewwindow'), $links['message']);
    }

    /**
     * Page actions do not depend on the "Extend time" button or on the students.
     */
    public function test_page_actions_without_extend_time_and_students(): void {
        $this->resetAfterTest();
        $actions = [['quiz_livequizmonitor', 'message', 'Message all', '/message/index.php', false]];

        $state = $this->get_state_with_students();
        $state->canextend = false;
        $this->use_page_actions($actions);
        $header = $this->render_header_actions($this->export($state));
        $this->assertStringNotContainsString('data-action="extend-bulk"', $header);
        $this->assertStringContainsString('data-page-action="quiz_livequizmonitor-message"', $header);

        $course = $this->getDataGenerator()->create_course();
        [$quiz, $cm] = $this->create_quiz_with_question($course);
        $context = $this->export(monitor_manager::get_state($course, $cm, $quiz, 0));
        $this->assertFalse($context['hasstudents']);
        $header = $this->render_header_actions($context);
        $this->assertMatchesRegularExpression('/data-action="extend-bulk"\s+disabled/', $header);
        $this->assertSame(1, preg_match('/<a [^>]*data-page-action="quiz_livequizmonitor-message"[^>]*>/', $header, $matches));
        $this->assertStringNotContainsString('disabled', $matches[0]);
    }

    /**
     * A plugin can limit its page actions with its own capability check.
     */
    public function test_page_actions_limited_to_a_capability(): void {
        $this->resetAfterTest();
        $state = $this->get_state_with_students();
        $course = get_course($state->courseid);
        $editingteacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->use_page_actions(
            [['quiz_livequizmonitor', 'message', 'Message all', '/message/index.php', false]],
            [],
            'mod/quiz:manage'
        );

        $this->setUser($editingteacher);
        $this->assertCount(1, $this->export($state)['pageactions']);

        $this->setUser($teacher);
        $this->assertSame([], $this->export($state)['pageactions']);
    }
}
