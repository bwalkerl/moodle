@mod @mod_assign @javascript
Feature: Change an individual grade calculation method
  In order to choose an agreed grade using multiple markers
  As a teacher
  I can select a calculation method for an individual grade

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | teacher2 | Teacher   | Two      | teacher2@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
    And the following "activity" exists:
      | activity              | assign       |
      | course                | C1           |
      | idnumber              | A1           |
      | name                  | Assignment 1 |
      | markingworkflow       | 1            |
      | markingallocation     | 1            |
      | markercount           | 2            |
      | multimarkmethod       | average      |
      | grade[modgrade_type]  | point        |
      | grade[modgrade_point] | 100          |
    And the following "mod_assign > marker_allocations" exist:
      | assign       | user     | marker   |
      | Assignment 1 | student1 | teacher1 |
      | Assignment 1 | student1 | teacher2 |
    And the following "mod_assign > marks" exist:
      | assign       | user     | marker   | mark | workflowstate  |
      | Assignment 1 | student1 | teacher1 | 99   | readyforreview |
      | Assignment 1 | student1 | teacher2 | 88   | readyforreview |

  Scenario: Change a grade calculation method using quick grading
    Given I am on the "A1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And I should see "Average mark" in the "Student One" "table_row"
    And ".resolution-name" "css_element" should not exist in the "Student Two" "table_row"
    And I click on "Quick grading" "checkbox"
    And "Grade resolution" "field" should exist in the "Student One" "table_row"
    And the "User grade" "field" should be disabled in the "Student One" "table_row"
    When I set the field "Grade resolution" in the "Student One" "table_row" to "Maximum mark"
    And ".loading-icon" "css_element" should exist in the "Student One" "table_row"
    And the field "Grade resolution" in the "Student One" "table_row" matches value "Maximum mark"
    And ".loading-icon" "css_element" should not exist in the "Student One" "table_row"
    And the field "User grade" in the "Student One" "table_row" matches value "99.0"
    And I click on "Save" "button" in the "sticky-footer" "region"
    And I press "Continue"
    Then the field "User grade" in the "Student One" "table_row" matches value "99.0"
    And I should see "Maximum mark" in the "Student One" "table_row"

  Scenario: Change a grade calculation method using the grading panel
    Given I am on the "A1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And I go to "Student One" "Assignment 1" activity advanced grading page
    And "Grade resolution" "field" should exist
    And the field "Grade resolution" matches value "Average mark"
    And the "Grade out of 100" "field" should be disabled
    When I set the field "Grade resolution" to "Maximum mark"
    And ".loading-icon" "css_element" should exist in the "#id_grade_label" "css_element"
    And the field "Grade resolution" matches value "Maximum mark"
    And ".loading-icon" "css_element" should not exist in the "#id_grade_label" "css_element"
    And the field "Grade out of 100" matches value "99.0"
    And I press "Save changes"
    And I follow "View all submissions"
    Then "Student One" row "Grade" column of "submissions" table should contain "99"
    And I should see "Maximum mark" in the "Student One" "table_row"

  Scenario: Manually edit a grade using quick grading
    Given I am on the "A1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And I click on "Quick grading" "checkbox"
    And "Grade resolution" "field" should exist in the "Student One" "table_row"
    And the "Manual grade" item should not exist in the "Actions" action menu
    And "Manual grade" "option" should not exist in the "Student One" "table_row"
    And the "User grade" "field" should be disabled in the "Student One" "table_row"
    When the following "role capability" exists:
      | role                          | editingteacher |
      | mod/assign:editresolvedgrades | allow          |
    And I am on the "A1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And "Manual grade" "option" should exist in the "Student One" "table_row"
    And the "User grade" "field" should be disabled in the "Student One" "table_row"
    And I set the field "Grade resolution" in the "Student One" "table_row" to "Manual grade"
    And the "User grade" "field" should be enabled in the "Student One" "table_row"
    And I set the field "User grade" in the "Student One" "table_row" to "95"
    And I click on "Save" "button" in the "sticky-footer" "region"
    And I press "Continue"
    Then the field "User grade" in the "Student One" "table_row" matches value "95"
    And I should see "Manual grade" in the "Student One" "table_row"
    And I set the field "User grade" in the "Student One" "table_row" to "50"
    And I set the field "Grade resolution" in the "Student One" "table_row" to "Maximum mark"
    And the "User grade" "field" should be disabled in the "Student One" "table_row"
    And the field "User grade" in the "Student One" "table_row" matches value "99"
    And I click on "Save" "button" in the "sticky-footer" "region"
    And I press "Continue"
    And the field "User grade" in the "Student One" "table_row" matches value "99"
    And I should see "Maximum mark" in the "Student One" "table_row"

  Scenario: Manually edit a grade using the grading panel
    Given I am on the "A1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And I go to "Student One" "Assignment 1" activity advanced grading page
    And "Grade resolution" "field" should exist
    And the "Grade out of 100" "field" should be disabled
    And the "Grade resolution" select box should not contain "Manual grade"
    When the following "role capability" exists:
      | role                          | editingteacher |
      | mod/assign:editresolvedgrades | allow          |
    And I go to "Student One" "Assignment 1" activity advanced grading page
    And the "Grade resolution" select box should contain "Manual grade"
    And I set the field "Grade resolution" to "Manual grade"
    And the "Grade out of 100" "field" should be enabled
    And I set the field "Grade out of 100" to "95"
    And I press "Save changes"
    And I follow "View all submissions"
    Then "Student One" row "Grade" column of "submissions" table should contain "95"
    And I should see "Manual grade" in the "Student One" "table_row"
    And I go to "Student One" "Assignment 1" activity advanced grading page
    And I set the field "Grade out of 100" to "50"
    And I set the field "Grade resolution" to "Maximum mark"
    And the "Grade out of 100" "field" should be disabled
    And the "value" attribute of "Grade out of 100" "field" should contain "99"
    And I press "Save changes"
    And I follow "View all submissions"
    And "Student One" row "Grade" column of "submissions" table should contain "99"
    And I should see "Maximum mark" in the "Student One" "table_row"
