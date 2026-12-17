moodle-quiz_livequizmonitor
===========================

[![Moodle Plugin CI](https://github.com/ssystems-de/moodle-quiz_livequizmonitor/actions/workflows/moodle-plugin-ci.yml/badge.svg?branch=main)](https://github.com/ssystems-de/moodle-quiz_livequizmonitor/actions?query=workflow%3A%22Moodle+Plugin+CI%22+branch%3Amain)

Moodle quiz report subplugin that gives teachers a real-time view of quiz attempts in progress — who is attempting, live progress, time remaining, and per-student supervision tools (notes, extend time, and related actions).

![The Live Monitor report showing attempt status counts and a table of students with their live progress and time remaining](docs/screenshot.png)


Requirements
------------

This plugin requires Moodle 4.5+


Motivation for this plugin
--------------------------

During supervised or high-stakes quizzes, teachers need a fast overview of who has started, who is still working, who may need help, and how much time is left — without opening every attempt individually. Moodle's built-in quiz reports are strong for after-the-fact analysis, but less suited to live invigilation.

This plugin adds a Live Monitor report that refreshes while the quiz runs, so supervisors can follow progress, filter the cohort, leave short notes, and take support actions (such as extending time) from one place.


Installation
------------

Install the plugin like any other plugin to folder
/mod/quiz/report/livequizmonitor

See http://docs.moodle.org/en/Installing_plugins for details on installing Moodle plugins


Usage & Settings
----------------

After installing the plugin, it is ready to use without the need for any configuration.

1. Open a quiz activity.
2. Go to the quiz **Results** tabs.
3. Select **Live Monitor**.

The report shows the current activity (and selected group, if group mode is used) and refreshes as students progress.

If you want to learn more about using quiz report plugins in Moodle, please see https://docs.moodle.org/en/Quiz_reports.


Capabilities
------------

This plugin also introduces these additional capabilities:

### quiz/livequizmonitor:view

Allows viewing the Live Monitor report for a quiz. It is assigned to the teacher, editing teacher, and manager roles by default (cloned from `mod/quiz:viewreports`). The capability carries the `RISK_PERSONAL` flag because the report exposes personal information about students.


Scheduled Tasks
---------------

This plugin does not add any additional scheduled tasks.


How this plugin works
---------------------

The Live Monitor is a quiz report page backed by AJAX/web services. On load and on a short poll interval it fetches a monitor state for the quiz (and optional group): status summary tiles, a filterable student table, progress, and time remaining.

Typical statuses include not started, in progress, idle (no recent attempt activity), and completed. From each student row, authorised users can open actions such as writing a supervision note or extending quiz time. Optional integrations (for example One Session unblock, or showing the quiz password) appear when the related plugins/settings are available.


Extending the monitor
---------------------

Other plugins can add information, filters, links for a single student and actions for all students to the Live Monitor without patching it, using the Moodle Hooks API. All hooks are listed under *Site administration > Development > Hooks overview* (tag `quiz_livequizmonitor`).

| Hook | Runs | Lets you |
|------|------|----------|
| `\quiz_livequizmonitor\hook\declare_filters` | page load and every poll, before `extend_rows` | declare filters with options for the filter toolbar, each filter is its own group |
| `\quiz_livequizmonitor\hook\extend_rows` | page load and every poll | add columns with a value per student, highlight rows as `info`, `warning` or `danger`, add links to the per-student actions menu, and mark which students match your filters |
| `\quiz_livequizmonitor\hook\declare_page_actions` | page load | add actions for all students of the active group to the header, next to *Extend time* |
| `\quiz_livequizmonitor\hook\before_monitor_page_render` | page load | load your own JavaScript on the monitor page |

`extend_rows` gives you `get_course()`, `get_cm()`, `get_quiz()`, `get_context()`, `get_groupid()`, `get_userids()` and `get_student_rows()`. The students are only those the current user may see (groups and access restrictions are applied). `get_student_rows()` returns the data of the monitor rows as the monitor computed it (no user records), so you can e.g. fill your column only for idle students. Available fields: `userid`, `fullname`, `email` (empty if the user may not see it), `status`, `attemptid`, `attemptendat` (in-progress attempts only), `endtime` (when the attempt was due to close, also for completed attempts; null if not started or there is no deadline), `timeremaining`, `progressanswered`, `progresstotal`.

`declare_filters` gives you `get_course()`, `get_cm()`, `get_quiz()` and `get_context()`, but no students: declare the filters that make sense for this quiz, e.g. only for quizzes that require Safe Exam Browser. The quiz is optional: without a quiz (e.g. for a site setting), course, course module and quiz are `null`, `get_context()` is the system context, and you declare every filter your plugin can offer. In `extend_rows`, `has_filter()` tells you whether a filter is declared for this quiz.

`declare_page_actions` gives you `get_course()`, `get_cm()`, `get_quiz()`, `get_context()` and `get_groupid()`, but no students. Use them to build the URL of your page and to check your own capabilities. The group is the active group of the monitor, already checked for the current user. `0` means all students the user may see, not "no restriction".

### Minimal example

```php
// local/sebstatus/db/hooks.php
$callbacks = [
    [
        'hook' => \quiz_livequizmonitor\hook\extend_rows::class,
        'callback' => [\local_sebstatus\monitor_callbacks::class, 'extend_rows'],
    ],
    [
        'hook' => \quiz_livequizmonitor\hook\declare_filters::class,
        'callback' => [\local_sebstatus\monitor_callbacks::class, 'declare_filters'],
    ],
    [
        'hook' => \quiz_livequizmonitor\hook\declare_page_actions::class,
        'callback' => [\local_sebstatus\monitor_callbacks::class, 'declare_page_actions'],
    ],
];
```

```php
// local/sebstatus/classes/monitor_callbacks.php
namespace local_sebstatus;

class monitor_callbacks {
    public static function declare_filters(\quiz_livequizmonitor\hook\declare_filters $hook): void {
        // Without a quiz (e.g. for a site setting), declare everything; with a quiz, only for SEB quizzes.
        $quiz = $hook->get_quiz();
        if ($quiz && !store::quiz_uses_seb($quiz)) {
            return;
        }
        $hook->add_filter(component: 'local_sebstatus', filter: 'battery', label: get_string('battery', 'local_sebstatus'));
        $hook->add_filter_option(component: 'local_sebstatus', filter: 'battery', option: 'low',
            label: get_string('lowbattery', 'local_sebstatus'), icon: new \core\output\pix_icon('i/warning', ''));
        $hook->add_filter_option(component: 'local_sebstatus', filter: 'battery', option: 'ok',
            label: get_string('batteryok', 'local_sebstatus'));
        $hook->add_filter(component: 'local_sebstatus', filter: 'network', label: get_string('network', 'local_sebstatus'));
        $hook->add_filter_option(component: 'local_sebstatus', filter: 'network', option: 'weak',
            label: get_string('weaknetwork', 'local_sebstatus'));
    }

    public static function extend_rows(\quiz_livequizmonitor\hook\extend_rows $hook): void {
        $hook->add_column(component: 'local_sebstatus', column: 'battery', label: get_string('battery', 'local_sebstatus'));
        // The filters are only declared for some quizzes: match them only where they are declared.
        $battery = $hook->has_filter(component: 'local_sebstatus', filter: 'battery');
        $network = $hook->has_filter(component: 'local_sebstatus', filter: 'network');
        // One query for all students of this request, used for the column, highlights, actions and filters.
        foreach (store::get_status($hook->get_userids()) as $userid => $status) {
            $hook->set_value(component: 'local_sebstatus', column: 'battery', userid: $userid,
                text: $status->battery . ' %', sortvalue: $status->battery);
            if ($status->battery < 15) {
                $hook->set_highlight($userid, $hook::SEVERITY_DANGER);
            }
            if ($battery) {
                $hook->add_filter_match(component: 'local_sebstatus', filter: 'battery',
                    option: $status->battery < 20 ? 'low' : 'ok', userid: $userid);
            }
            if ($network && $status->weaknetwork) {
                $hook->add_filter_match(component: 'local_sebstatus', filter: 'network', option: 'weak', userid: $userid);
            }
            $hook->add_action($userid, get_string('connectionlog', 'local_sebstatus'),
                new \moodle_url('/local/sebstatus/log.php', ['userid' => $userid]),
                new \core\output\pix_icon('i/info', ''), true);
        }
    }

    public static function declare_page_actions(\quiz_livequizmonitor\hook\declare_page_actions $hook): void {
        // Only hides the button: message.php has to check the capability and the group again.
        if (!has_capability('local/sebstatus:message', $hook->get_context())) {
            return;
        }
        $hook->add_action(
            component: 'local_sebstatus',
            name: 'messageall',
            label: get_string('messageall', 'local_sebstatus'),
            url: new \moodle_url('/local/sebstatus/message.php', [
                'cmid' => $hook->get_cm()->id,
                'groupid' => $hook->get_groupid(),
            ]),
            icon: new \core\output\pix_icon('t/message', ''),
        );
    }
}
```

### Rules

- **Components and names**: pass the component of your plugin (e.g. `local_sebstatus`) and the name of the column, filter, option or page action separately. The component is checked with `PARAM_COMPONENT`, names with `PARAM_ALPHANUM` (letters and digits only). They are checked, not cleaned: an invalid value throws a `coding_exception`. Names are keys, not text for users: use a stable key such as an id from your data, and put the text into the label. The monitor builds the ids, e.g. `local_sebstatus-battery`.
- **Columns** appear after the built-in columns, before *Actions*, and can be sorted and hidden like built-in columns. Pass `defaulthidden: true` to `add_column()` to hide a column until the user shows it.
- **Values**: `set_value()` takes plain text (escaped). `set_html_value()` takes HTML, which is cleaned (no scripts or event handlers). The optional sort value can be a number or text; without it, rows sort by the visible text. Rows without a value sort last. The search box also finds the visible text of your values (not markup or sort values), even when the user has hidden the column.
- **Highlights**: if several plugins highlight the same row, the highest severity wins (`danger` > `warning` > `info`).
- **Actions for one student** (`add_action()` in `extend_rows`) are plain links (`moodle_url`) in the actions menu of the student, shown after the built-in entries. Interactive actions are not supported; use the page hook and your own JavaScript instead.
- **Actions for all students** (`add_action()` in `declare_page_actions`) are buttons in the header, after *Extend time*, in declaration order. They apply to the active group, not to the current filters. Each button is a plain link to your URL and opens in the same tab. Pass `newtab: true` to open it in a new tab, e.g. to keep the monitor open. It is always enabled, also when there are no students or nobody is in progress. To open a dialog instead, handle the click in your own JavaScript (see below).
- **Downloads**: if the URL of an action returns a file, e.g. a CSV export, pass `newtab: true`. This applies to actions for one student and for all students. After a download in the same tab, the monitor notices failed refreshes only after 30 seconds, because the browser treats the click as leaving the page.
- **Security of actions for all students**: the monitor only shows the button, it does not protect your action. Your page or web service has to:
  - check the login and the access to the course module,
  - check your own capabilities again, not only in the callback,
  - check that the user may access the group it receives; `0` means all students the user may see,
  - find the affected students itself, limited to those the user may see; the monitor may list fewer students than the group has, e.g. because of access restrictions,
  - show a form or ask for confirmation, and change data only with a valid `sesskey`. Opening the URL alone must not change anything.
- **Filters**: declare a filter with `add_filter($component, $filter, $label)` and its options with `add_filter_option($component, $filter, $option, $label, $icon)`. A plugin can declare several filters. Each filter is its own group in the filter toolbar, after the built-in groups, with *All* first and the number of matching students per option; a filter without options is not shown. In `extend_rows`, mark matching students with `add_filter_match($component, $filter, $option, $userid)`, but only for filters for which `has_filter()` is true. Like the status filter, users can select one option per filter; filters, also of the same plugin, and the other active filters combine with AND. A student may match several options of a filter.
- **Errors**: exceptions thrown by your callback are not caught, as with any other Moodle hook. Programming errors that do not depend on data throw a `coding_exception`: an invalid component or name, a duplicate column, filter, option or page action, a value for a column that is not registered, an unknown severity, an option for a filter that is not declared, a match for a filter that is not declared. Register your columns unconditionally and leave values empty instead; match only declared filters. Some problems may come from data and only trigger a developer debugging message: a column, filter, option or page action with an empty label shows its name instead, an action for one student with an empty label is left out, and a match for an option that is not declared is ignored. Values, highlights, actions and matches for users who are not shown in the monitor are ignored silently.
- **Performance**: `extend_rows` runs on every poll, about every 5 seconds for every open monitor. Load your data for all students in one batch and cache external data. `declare_filters` runs on every poll too: do not load per-student data there, mark matches in `extend_rows` with the data you load anyway. `declare_page_actions` only runs on page load.
- **Permissions**: hooks only run for users with `quiz/livequizmonitor:view`. Add your own capability checks inside your callback if needed.
- **New columns, filters, options and page actions** appear after a page reload; the page header, the table header and the filter toolbar are not rebuilt during polling. Counts and matches update on every poll; a selected option that is no longer declared stops filtering.

### JavaScript

Load your module in the page hook:

```php
public static function before_monitor_page_render(\quiz_livequizmonitor\hook\before_monitor_page_render $hook): void {
    $hook->get_page()->requires->js_call_amd('local_sebstatus/monitor_gauge', 'init');
}
```

To handle the click on an action for all students, find its button by the attribute `data-page-action`. The value is the component and the name of the action:

```js
// local/sebstatus/amd/src/message_all.js
export const init = () => {
    const button = document.querySelector('[data-page-action="local_sebstatus-messageall"]');
    button?.addEventListener('click', (event) => {
        event.preventDefault();
        // Open your own dialog. The URL in button.href has the course module and the group.
    });
};
```

The attribute is the only part of the button you can rely on; its classes, element type and position may change. The button is missing if your callback did not declare it. It is not replaced during polling, so one listener is enough. Until your script is loaded, a click opens the URL, so the page behind it has to work on its own.

The monitor dispatches these events on its root element `[data-region="live-quiz-monitor"]`:

| Event | When | `event.detail` |
|-------|------|----------------|
| `quiz_livequizmonitor:staterefreshed` | after each poll, once the table is in sync | `{state}` |
| `quiz_livequizmonitor:rowrendered` | after a row was inserted or its data changed | `{row, student}` |

```js
import {eventTypes} from 'quiz_livequizmonitor/events';

export const init = () => {
    const root = document.querySelector('[data-region="live-quiz-monitor"]');
    root?.addEventListener(eventTypes.rowRendered, ({detail}) => {
        const cell = detail.row.querySelector('[data-colcontent="local_sebstatus-battery"]');
        // Decorate your own cell.
    });
};
```

For watchers on the monitor's reactive state, use `getReactive()` from `quiz_livequizmonitor/monitor`. It returns a promise that resolves once the monitor is initialised. Treat the state as read-only and do not change the monitor's own markup.

Theme support
-------------

This plugin is developed and tested on Moodle Core's Boost theme.
It should also work with Boost child themes, including Moodle Core's Classic theme. However, we can't support any other theme than Boost.


Plugin repositories
-------------------

This plugin is published and regularly updated in the Moodle plugins repository:
https://marketplace.moodle.com/plugins/quiz_livequizmonitor

The latest development version can be found on Github:
https://github.com/ssystems-de/moodle-quiz_livequizmonitor


Bug and problem reports
-----------------------

This plugin is carefully developed and thoroughly tested, but bugs and problems can always appear.

Please report bugs and problems on Github:
https://github.com/ssystems-de/moodle-quiz_livequizmonitor/issues


Community feature proposals
---------------------------

The functionality of this plugin is primarily implemented for the needs of our clients and published as-is to the community. We are aware that members of the community will have other needs and would love to see them solved by this plugin.

Please issue feature proposals on Github:
https://github.com/ssystems-de/moodle-quiz_livequizmonitor/issues

Please create pull requests on Github:
https://github.com/ssystems-de/moodle-quiz_livequizmonitor/pulls


Paid support
------------

We are always interested to read about your issues and feature proposals or even get a pull request from you on Github. However, please note that our time for working on community Github issues is limited.

As solution provider, we also offer paid support for this plugin. If you are interested, please have a look at our services on [ssystems.de](https://www.ssystems.de/) or get in touch with us directly via vertrieb@ssystems.de.


Moodle release support
----------------------

This plugin is only maintained for the most recent major release of Moodle as well as the most recent LTS release of Moodle. Bugfixes are backported to the LTS release. However, new features and improvements are not necessarily backported to the LTS release.

Apart from these maintained releases, previous versions of this plugin which work in legacy major releases of Moodle are still available as-is without any further updates in the Moodle Plugins repository.

There may be several weeks after a new major release of Moodle has been published until we can do a compatibility check and fix problems if necessary. If you encounter problems with a new major release of Moodle - or can confirm that this plugin still works with a new major release - please let us know on Github.

If you are running a legacy version of Moodle, but want or need to run the latest version of this plugin, you can get the latest version of the plugin, remove the line starting with $plugin->requires from version.php and use this latest plugin version then on your legacy Moodle. However, please note that you will run this setup completely at your own risk. We can't support this approach in any way and there is an undeniable risk for erratic behavior.


Translating this plugin
-----------------------

This Moodle plugin is shipped with an english language pack only. All translations into other languages must be managed through AMOS (https://lang.moodle.org) by what they will become part of Moodle's official language pack.

As the plugin creator, we manage the translation into german for our own local needs on AMOS. Please contribute your translation into all other languages in AMOS where they will be reviewed by the official language pack maintainers for Moodle.


Right-to-left support
---------------------

This plugin has not been tested with Moodle's support for right-to-left (RTL) languages.
If you want to use this plugin with a RTL language and it doesn't work as-is, you are free to send us a pull request on Github with modifications.


Credits
-------

This plugin was developed as a MoodleMoot DACH 2026 project and won first prize.

The project team was formed of people from [ssystems GmbH](https://www.ssystems.de/) and [UCL](https://www.ucl.ac.uk/).


Maintainers
-----------

The plugin is maintained by\
ssystems GmbH


Copyright
---------

The copyright of this plugin is held by\
ssystems GmbH

Individual copyrights of individual developers are tracked in PHPDoc comments and Git commits.
