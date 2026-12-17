@quiz_livequizmonitor @mod @mod_quiz @quiz @report
Feature: Other plugins add actions for all students to the Live Quiz Monitor
  In order to act on all students of my group at once
  As a teacher
  I need actions of other plugins in the header of the live monitor

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | teacher1 | Terry     | Teacher  | teacher1@test.com |
      | student1 | Student   | ONE      | student1@test.com |
      | student2 | Student   | TWO      | student2@test.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity | name   | course | timelimit | groupmode |
      | quiz     | Quiz 1 | C1     | 600       | 1         |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype       | name | questiontext |
      | Test questions   | shortanswer | SA1  | What is 2+2? |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | SA1      | 1    |
    And I log in as "teacher1"

  @javascript
  Scenario: Page actions of several plugins are shown in order after the Extend time button
    Given the live quiz monitor extension fixture is enabled
    When I am on the live monitor report for "Quiz 1"
    Then "Fixture page action" "link" should appear after "[data-action='extend-bulk']" "css_element"
    And "Fixture dialog action" "link" should appear after "Fixture page action" "link"
    And "Second page action" "link" should appear after "Fixture dialog action" "link"

  @javascript
  Scenario: Page actions link to the quiz and the active group
    Given the live quiz monitor extension fixture is enabled
    When I am on the live monitor report for "Quiz 1"
    Then the page action "Fixture page action" should link to quiz "Quiz 1" and group "All participants"
    And the page action "Fixture dialog action" should link to quiz "Quiz 1" and group "All participants"
    And the page action "Second page action" should link to quiz "Quiz 1" and group "All participants"
    When I select "Group A" from the "Separate groups" singleselect
    Then the page action "Fixture page action" should link to quiz "Quiz 1" and group "Group A"
    And the page action "Fixture dialog action" should link to quiz "Quiz 1" and group "Group A"
    And the page action "Second page action" should link to quiz "Quiz 1" and group "Group A"
    When I select "Group B" from the "Separate groups" singleselect
    Then the page action "Fixture page action" should link to quiz "Quiz 1" and group "Group B"
    And the page action "Fixture dialog action" should link to quiz "Quiz 1" and group "Group B"
    And the page action "Second page action" should link to quiz "Quiz 1" and group "Group B"

  @javascript
  Scenario: A page action opens the page of the plugin
    Given the live quiz monitor extension fixture is enabled
    And I am on the live monitor report for "Quiz 1"
    When I click on "Fixture page action" "link"
    Then the url should match "/mod/quiz/view\.php"
    And "[data-region='live-quiz-monitor']" "css_element" should not exist

  @javascript
  Scenario: A plugin handles the click on its page action in its own script after a refresh
    Given the live quiz monitor extension fixture is enabled
    And I am on the live monitor report for "Quiz 1"
    And I wait "6" seconds
    And "body[data-lqm-fixture-refreshed='1']" "css_element" should exist
    When I click on "Fixture dialog action" "link"
    Then "body[data-lqm-fixture-page-action='dialog']" "css_element" should exist
    And "[data-region='live-quiz-monitor']" "css_element" should exist

  @javascript
  Scenario: The script of one plugin does not handle a page action of the same name of another plugin
    Given the live quiz monitor extension fixture is enabled
    And I am on the live monitor report for "Quiz 1"
    When I click on "Second page action" "link"
    Then the url should match "/mod/quiz/view\.php"

  @javascript
  Scenario: Without page actions the header has no additional buttons
    When I am on the live monitor report for "Quiz 1"
    Then "[data-action='extend-bulk']" "css_element" should exist
    And "[data-page-action]" "css_element" should not exist
