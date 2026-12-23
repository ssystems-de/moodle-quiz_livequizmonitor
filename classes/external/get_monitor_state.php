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
 * External API for polling live monitor state.
 *
 * @package   quiz_livequizmonitor
 * @copyright 2026 SSYSTEMS
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quiz_livequizmonitor\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\external_multiple_structure;
use quiz_livequizmonitor\local\manager\monitor_manager;
use quiz_livequizmonitor\local\manager\supervision_scope_manager;

/**
 * Returns monitor state for AJAX polling.
 */
class get_monitor_state extends external_api {
    /**
     * Parameter description.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'groupid' => new external_value(PARAM_INT, 'Group id filter', VALUE_DEFAULT, 0),
            'sortcolumn' => new external_value(PARAM_ALPHANUMEXT, 'Sort column name', VALUE_DEFAULT, 'status'),
            'sortdirection' => new external_value(PARAM_ALPHA, 'Sort direction', VALUE_DEFAULT, 'asc'),
        ]);
    }

    /**
     * Execute the external function.
     *
     * @param int $cmid Course module id.
     * @param int $groupid Group id.
     * @param string $sortcolumn Sort column name.
     * @param string $sortdirection Sort direction.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $groupid = 0,
        string $sortcolumn = 'status',
        string $sortdirection = 'asc'
    ): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'sortcolumn' => $sortcolumn,
            'sortdirection' => $sortdirection,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'quiz');
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $context = context_module::instance($cm->id);

        self::validate_context($context);
        require_capability('quiz/livequizmonitor:view', $context);

        $groupid = supervision_scope_manager::resolve_group((int) $params['groupid'], $cm, $context);

        $state = monitor_manager::get_state(
            $course,
            $cm,
            $quiz,
            $groupid,
            (string) $params['sortcolumn'],
            (string) $params['sortdirection']
        );

        return self::export_state($state);
    }

    /**
     * Return structure description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::state_structure();
    }

    /**
     * External structure for monitor state.
     *
     * @return external_single_structure
     */
    protected static function state_structure(): external_single_structure {
        $statuscount = new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Count'),
            'percent' => new external_value(PARAM_INT, 'Percent'),
            'label' => new external_value(PARAM_TEXT, 'Label'),
            'statusclass' => new external_value(PARAM_TEXT, 'CSS class'),
        ]);

        $student = new external_single_structure([
            'userid' => new external_value(PARAM_INT, 'User id'),
            'fullname' => new external_value(PARAM_TEXT, 'Full name'),
            'firstinitial' => new external_value(PARAM_TEXT, 'Initial of first name'),
            'lastinitial' => new external_value(PARAM_TEXT, 'Initial of last name'),
            'identity' => new external_multiple_structure(
                new external_single_structure([
                    'column' => new external_value(PARAM_ALPHANUMEXT, 'Column id, e.g. idnumber or profile_field_upi'),
                    'value' => new external_value(PARAM_TEXT, 'Value to show'),
                ]),
                'Student details chosen in the site settings, in column order',
                VALUE_DEFAULT,
                []
            ),
            'status' => new external_value(PARAM_ALPHA, 'Status'),
            'statuslabel' => new external_value(PARAM_TEXT, 'Status label'),
            'statusclass' => new external_value(PARAM_TEXT, 'Bootstrap badge CSS classes'),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id', VALUE_OPTIONAL),
            'progressanswered' => new external_value(PARAM_INT, 'Answered count'),
            'progresstotal' => new external_value(PARAM_INT, 'Total questions'),
            'progresstext' => new external_value(PARAM_TEXT, 'Progress text'),
            'progresspercent' => new external_value(PARAM_INT, 'Progress bar fill 0-100'),
            'progressbarclass' => new external_value(PARAM_TEXT, 'Bootstrap progress-bar CSS class'),
            'timeremaining' => new external_value(PARAM_INT, 'Seconds remaining', VALUE_OPTIONAL),
            'timeremainingdisplay' => new external_value(PARAM_TEXT, 'Formatted time remaining'),
            'hastimer' => new external_value(PARAM_BOOL, 'Has countdown timer'),
            // PARAM_RAW: the text of extension columns may contain "<" (e.g. "battery <20%"), which
            // PARAM_TEXT rejects. The browser only searches in it, it is never shown.
            'searchtext' => new external_value(PARAM_RAW, 'Lowercase search haystack'),
            'attemptendat' => new external_value(PARAM_INT, 'Attempt deadline timestamp', VALUE_OPTIONAL),
            'endtime' => new external_value(PARAM_INT, 'Attempt deadline timestamp, also for completed attempts', VALUE_OPTIONAL),
            'endtimedisplay' => new external_value(PARAM_TEXT, 'Formatted end time'),
            'endtimedate' => new external_value(PARAM_TEXT, 'Formatted end date, or empty if on the start date'),
            'canextend' => new external_value(PARAM_BOOL, 'Viewer may extend time'),
            'hasnote' => new external_value(PARAM_BOOL, 'Student has a saved note'),
            'hasuseroverride' => new external_value(PARAM_BOOL, 'Student has a user override'),
            'hasusertimeoverride' => new external_value(PARAM_BOOL, 'Student has a time-related user override'),
            'hasgroupoverride' => new external_value(PARAM_BOOL, 'Student belongs to a group with an override'),
            'hasgrouptimeoverride' => new external_value(PARAM_BOOL, 'Student belongs to a group with a time-related override'),
            'hastimeoverride' => new external_value(PARAM_BOOL, 'Student has a time-related override, either user or group'),
            'timeoverrideflaglabel' => new external_value(PARAM_TEXT, 'Tooltip for the time override badge'),
            'isblocked' => new external_value(PARAM_BOOL, 'Student blocked by onesession'),
            'unblockactionenabled' => new external_value(PARAM_BOOL, 'Unblock action enabled for viewer'),
            'extensioncells' => new external_multiple_structure(
                new external_single_structure([
                    'column' => new external_value(PARAM_ALPHANUMEXT, 'Extension column id'),
                    'display' => new external_value(PARAM_RAW, 'Cleaned HTML to display'),
                    'sortvalue' => new external_value(PARAM_RAW, 'Value to sort by'),
                    'sortnumeric' => new external_value(PARAM_BOOL, 'Whether the sort value is numeric'),
                ]),
                'Values of extension columns'
            ),
            'highlight' => new external_value(PARAM_ALPHA, 'Row highlight: empty, info, warning or danger'),
            'extensionactions' => new external_multiple_structure(
                new external_single_structure([
                    // Labels of other plugins are PARAM_RAW: they may contain "<", which PARAM_TEXT
                    // rejects. The templates escape them.
                    'label' => new external_value(PARAM_RAW, 'Link text'),
                    'url' => new external_value(PARAM_URL, 'Link target'),
                    'iconkey' => new external_value(PARAM_RAW, 'Pix icon key, empty for none'),
                    'iconcomponent' => new external_value(PARAM_COMPONENT, 'Pix icon component, empty for none'),
                    'newtab' => new external_value(PARAM_BOOL, 'Open in a new tab'),
                ]),
                'Row actions added by other plugins'
            ),
            'filtermatches' => new external_multiple_structure(
                new external_single_structure([
                    'filter' => new external_value(PARAM_ALPHANUMEXT, 'Filter id'),
                    'options' => new external_multiple_structure(
                        new external_value(PARAM_ALPHANUM, 'Option id')
                    ),
                ]),
                'Filter options the student matches'
            ),
        ]);

        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'CM id'),
            'quizid' => new external_value(PARAM_INT, 'Quiz id'),
            'quizname' => new external_value(PARAM_TEXT, 'Quiz name'),
            'quizpassword' => new external_value(PARAM_RAW, 'Quiz password'),
            'sebquitpassword' => new external_value(PARAM_RAW, 'Safe Exam Browser quit password'),
            'updatedat' => new external_value(PARAM_INT, 'Updated timestamp'),
            'totalstudents' => new external_value(PARAM_INT, 'Total students'),
            'hasstudents' => new external_value(PARAM_BOOL, 'Has students'),
            'canextend' => new external_value(PARAM_BOOL, 'Viewer may extend time'),
            'inprogresscount' => new external_value(PARAM_INT, 'In-progress student count'),
            'idlecount' => new external_value(PARAM_INT, 'Idle student count'),
            'onesessionactive' => new external_value(PARAM_BOOL, 'Onesession rule active for quiz'),
            'canunblock' => new external_value(PARAM_BOOL, 'Viewer may unblock attempts'),
            'canviewattempts' => new external_value(PARAM_BOOL, 'Viewer may view student attempts'),
            'canviewlogs' => new external_value(PARAM_BOOL, 'Viewer may view student logs'),
            'canviewoverrides' => new external_value(PARAM_BOOL, 'Viewer may see override information'),
            'nooverridecount' => new external_value(PARAM_INT, 'Students with neither a user nor a (relevant) group override'),
            'useroverridecount' => new external_value(PARAM_INT, 'Students with a user override'),
            'groupoverridecount' => new external_value(PARAM_INT, 'Students with a (relevant) group override'),
            'summary' => new external_single_structure([
                'notstarted' => $statuscount,
                'idle' => $statuscount,
                'inprogress' => $statuscount,
                'completed' => $statuscount,
            ]),
            'students' => new external_multiple_structure($student),
            'extensioncolumns' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_ALPHANUMEXT, 'Extension column id'),
                    'label' => new external_value(PARAM_RAW, 'Column header'),
                    'defaulthidden' => new external_value(PARAM_BOOL, 'Hidden until the user shows it'),
                ]),
                'Columns added by other plugins'
            ),
            'filters' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_ALPHANUMEXT, 'Filter id'),
                    'label' => new external_value(PARAM_RAW, 'Filter label'),
                    'options' => new external_multiple_structure(
                        new external_single_structure([
                            'id' => new external_value(PARAM_ALPHANUM, 'Option id'),
                            'label' => new external_value(PARAM_RAW, 'Option label'),
                            'iconkey' => new external_value(PARAM_RAW, 'Pix icon key, empty for none'),
                            'iconcomponent' => new external_value(PARAM_COMPONENT, 'Pix icon component, empty for none'),
                            'count' => new external_value(PARAM_INT, 'Students matching this option'),
                        ])
                    ),
                ]),
                'Filters declared by other plugins'
            ),
            'sortcolumn' => new external_value(PARAM_ALPHANUMEXT, 'Sort column'),
            'sortdirection' => new external_value(PARAM_ALPHA, 'Sort direction'),
        ]);
    }

    /**
     * Convert manager state object to plain array for external API.
     *
     * @param \stdClass $state Monitor state.
     * @return array
     */
    protected static function export_state(\stdClass $state): array {
        $students = [];
        foreach ($state->students as $row) {
            $entry = [
                'userid' => $row->userid,
                'fullname' => $row->fullname,
                'firstinitial' => $row->firstinitial,
                'lastinitial' => $row->lastinitial,
                'status' => $row->status,
                'statuslabel' => $row->statuslabel,
                'statusclass' => $row->statusclass,
                'progressanswered' => $row->progressanswered,
                'progresstotal' => $row->progresstotal,
                'progresstext' => $row->progresstext,
                'progresspercent' => $row->progresspercent,
                'progressbarclass' => $row->progressbarclass,
                'timeremainingdisplay' => $row->timeremainingdisplay,
                'hastimer' => (bool) $row->hastimer,
                'endtimedisplay' => (string) $row->endtimedisplay,
                'endtimedate' => (string) ($row->endtimedate ?? ''),
                'identity' => $row->identity ?? [],
                'searchtext' => $row->searchtext,
                'canextend' => (bool) $row->canextend,
                'hasnote' => (bool) ($row->hasnote ?? false),
                'hasuseroverride' => (bool) ($row->hasuseroverride ?? false),
                'hasusertimeoverride' => (bool) ($row->hasusertimeoverride ?? false),
                'hasgroupoverride' => (bool) ($row->hasgroupoverride ?? false),
                'hasgrouptimeoverride' => (bool) ($row->hasgrouptimeoverride ?? false),
                'hastimeoverride' => (bool) ($row->hastimeoverride ?? false),
                'timeoverrideflaglabel' => (string) ($row->timeoverrideflaglabel ?? ''),
                'isblocked' => (bool) ($row->isblocked ?? false),
                'unblockactionenabled' => (bool) ($row->unblockactionenabled ?? false),
                'extensioncells' => $row->extensioncells ?? [],
                'highlight' => (string) ($row->highlight ?? ''),
                'extensionactions' => $row->extensionactions ?? [],
                'filtermatches' => $row->filtermatches ?? [],
            ];
            if ($row->attemptid !== null) {
                $entry['attemptid'] = $row->attemptid;
            }
            if ($row->timeremaining !== null) {
                $entry['timeremaining'] = (int) $row->timeremaining;
            }
            if ($row->attemptendat !== null) {
                $entry['attemptendat'] = (int) $row->attemptendat;
            }
            if ($row->endtime !== null) {
                $entry['endtime'] = (int) $row->endtime;
            }
            $students[] = $entry;
        }

        $summary = $state->summary;
        return [
            'cmid' => $state->cmid,
            'quizid' => $state->quizid,
            'quizname' => $state->quizname,
            'quizpassword' => $state->quizpassword,
            'sebquitpassword' => $state->sebquitpassword,
            'updatedat' => $state->updatedat,
            'totalstudents' => $state->totalstudents,
            'hasstudents' => (bool) $state->hasstudents,
            'canextend' => (bool) ($state->canextend ?? false),
            'inprogresscount' => (int) ($state->inprogresscount ?? $summary->inprogress->count),
            'idlecount' => (int) ($state->idlecount ?? $summary->idle->count),
            'onesessionactive' => (bool) ($state->onesessionactive ?? false),
            'canunblock' => (bool) ($state->canunblock ?? false),
            'canviewattempts' => (bool) ($state->canviewattempts ?? false),
            'canviewlogs' => (bool) ($state->canviewlogs ?? false),
            'canviewoverrides' => (bool) ($state->canviewoverrides ?? false),
            'nooverridecount' => (int) ($state->nooverridecount ?? 0),
            'useroverridecount' => (int) ($state->useroverridecount ?? 0),
            'groupoverridecount' => (int) ($state->groupoverridecount ?? 0),
            'summary' => [
                'notstarted' => (array) $summary->notstarted,
                'idle' => (array) $summary->idle,
                'inprogress' => (array) $summary->inprogress,
                'completed' => (array) $summary->completed,
            ],
            'students' => $students,
            'extensioncolumns' => $state->extensioncolumns ?? [],
            'filters' => $state->filters ?? [],
            'sortcolumn' => $state->sortcolumn,
            'sortdirection' => $state->sortdirection,
        ];
    }
}
