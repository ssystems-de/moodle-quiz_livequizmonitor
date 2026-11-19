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

Other plugins can add information, filters and links to the Live Monitor without patching it, using the Moodle Hooks API. All hooks are listed under *Site administration > Development > Hooks overview* (tag `quiz_livequizmonitor`).

| Hook | Runs | Lets you |
|------|------|----------|
| `\quiz_livequizmonitor\hook\declare_filters` | page load and every poll, before `extend_rows` | declare filters for the filter toolbar, in one group per plugin |
| `\quiz_livequizmonitor\hook\extend_rows` | page load and every poll | add columns with a value per student, highlight rows as `info`, `warning` or `danger`, add links to the per-student actions menu, and mark which students match your filters |
| `\quiz_livequizmonitor\hook\before_monitor_page_render` | page load | load your own JavaScript on the monitor page |

`extend_rows` gives you `get_course()`, `get_cm()`, `get_quiz()`, `get_context()`, `get_groupid()`, `get_userids()` and `get_student_rows()`. The students are only those the current user may see (groups and access restrictions are applied). `get_student_rows()` returns the data of the monitor rows as the monitor computed it (no user records), so you can e.g. fill your column only for idle students. Available fields: `userid`, `fullname`, `email` (empty if the user may not see it), `status`, `attemptid`, `attemptendat` (in-progress attempts only), `endtime` (when the attempt was due to close, also for completed attempts; null if not started or there is no deadline), `timeremaining`, `progressanswered`, `progresstotal`.

`declare_filters` gives you `get_course()`, `get_cm()`, `get_quiz()` and `get_context()`, but no students: declare the filters that make sense for this quiz, e.g. only for quizzes that require Safe Exam Browser. In `extend_rows`, `get_filters()` returns the filters declared for this quiz.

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
];
```

```php
// local/sebstatus/classes/monitor_callbacks.php
namespace local_sebstatus;

class monitor_callbacks {
    public static function declare_filters(\quiz_livequizmonitor\hook\declare_filters $hook): void {
        if (!store::quiz_uses_seb($hook->get_quiz())) {
            return;
        }
        $hook->add_filter_group('local_sebstatus', get_string('pluginname', 'local_sebstatus'));
        $hook->add_filter('local_sebstatus-lowbattery', get_string('lowbattery', 'local_sebstatus'),
            new \core\output\pix_icon('i/warning', ''));
    }

    public static function extend_rows(\quiz_livequizmonitor\hook\extend_rows $hook): void {
        $hook->add_column('local_sebstatus-battery', get_string('battery', 'local_sebstatus'));
        // The filter is only declared for some quizzes: match it only where it is declared.
        $lowbattery = isset($hook->get_filters()['local_sebstatus-lowbattery']);
        // One query for all students of this request, used for the column, highlights, actions and filters.
        foreach (store::get_battery_levels($hook->get_userids()) as $userid => $level) {
            $hook->set_value('local_sebstatus-battery', $userid, $level . ' %', $level);
            if ($level < 15) {
                $hook->set_highlight($userid, $hook::SEVERITY_DANGER);
            }
            if ($lowbattery && $level < 20) {
                $hook->add_filter_match('local_sebstatus-lowbattery', $userid);
            }
            $hook->add_action($userid, get_string('connectionlog', 'local_sebstatus'),
                new \moodle_url('/local/sebstatus/log.php', ['userid' => $userid]),
                new \core\output\pix_icon('i/info', ''), true);
        }
    }
}
```

### Rules

- **Column ids** are `<component>-<name>`, e.g. `local_sebstatus-battery`, where `component` is your plugin and `name` may only contain lowercase letters and digits. Pass the full id to `add_column()`, `set_value()` and `set_html_value()`. Columns appear after the built-in columns, before *Actions*, and can be sorted and hidden like built-in columns. Pass `defaulthidden: true` to `add_column()` to hide a column until the user shows it.
- **Values**: `set_value()` takes plain text (escaped). `set_html_value()` takes HTML, which is cleaned (no scripts or event handlers). The optional sort value can be a number or text; without it, rows sort by the visible text. Rows without a value sort last. The search box also finds the visible text of your values (not markup or sort values), even when the user has hidden the column.
- **Highlights**: if several plugins highlight the same row, the highest severity wins (`danger` > `warning` > `info`).
- **Actions** are plain links (`moodle_url`), shown after the built-in entries. Interactive actions are not supported; use the page hook and your own JavaScript instead.
- **Filters**: declare a group for your plugin with `add_filter_group('<component>', $label)`, then its filters with `add_filter('<component>-<name>', $label, $icon)`; filter ids follow the column id rules, and the component part decides the group. Each group is shown in the filter toolbar with your label, after the built-in groups, with the number of matching students per filter and an *All* entry. In `extend_rows`, mark matching students with `add_filter_match($id, $userid)`, but only for filters returned by `get_filters()`. Like the status filter, users can select one filter per group; filters of different plugins and the other active filters combine with AND. If a combination of your data matters within your plugin, offer it as a filter of its own.
- **Errors**: exceptions thrown by your callback are not caught, as with any other Moodle hook. Programming errors that do not depend on data throw a `coding_exception`: an invalid or duplicate column id, a value for a column that is not registered, an unknown severity, an invalid component or filter id, a second group for a component, a duplicate filter id, a filter whose component has no group, a match for a filter that is not declared. Register your columns unconditionally and leave values empty instead; match only declared filters. Empty labels may come from data, so they only trigger a developer debugging message: the column, action, filter group or filter is not shown, and values or matches for it are ignored. Values, highlights, actions and matches for users who are not shown in the monitor are ignored silently.
- **Performance**: `extend_rows` runs on every poll, about every 5 seconds for every open monitor. Load your data for all students in one batch and cache external data. `declare_filters` runs on every poll too: do not load per-student data there, mark matches in `extend_rows` with the data you load anyway.
- **Permissions**: hooks only run for users with `quiz/livequizmonitor:view`. Add your own capability checks inside your callback if needed.
- **New columns and filters** appear after a page reload; the table header and the filter toolbar are not rebuilt during polling. Filter counts and matches update on every poll; a selected filter that is no longer declared stops filtering.

### JavaScript

Load your module in the page hook:

```php
public static function before_monitor_page_render(\quiz_livequizmonitor\hook\before_monitor_page_render $hook): void {
    $hook->get_page()->requires->js_call_amd('local_sebstatus/monitor_gauge', 'init');
}
```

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
