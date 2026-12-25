# Behat scenarios for block_assessmentsummary.
#
# @package    block_assessmentsummary
# @copyright  2026 Aaron Chakerian
# @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
@block @block_assessmentsummary
Feature: The assessment summary block lists a course's assessments
  In order to plan my work
  As a student
  I need to see each assessment's weight and due date

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | showactivitydates |
      | Course 1 | C1        | 1                 |
      | Course 2 | C2        | 1                 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | teacher1 | C2     | editingteacher |
      | student1 | C2     | student        |
    # Created out of date order, so the table has to sort them.
    And the following "activities" exist:
      | activity | course | name           | grade | duedate              |
      | assign   | C1     | Project report | 40    | ##1 May 2030 23:55## |
      | assign   | C1     | Quiz 1         | 10    | ##1 March 2030 17:00## |
    And the following "grade items" exist:
      | itemname   | course | grademax |
      | Final exam | C1     | 50       |

  Scenario: Student sees assessments in due date order
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then the following should exist in the "Assessments" table:
      | Assessment     | Weight | Due         |
      | Final exam     | 50%    | No date set |
    And the following should exist in the "Assessments" table:
      | Assessment     | Weight |
      | Quiz 1         | 10%    |
      | Project report | 40%    |
    And "Quiz 1" "text" should appear before "Project report" "text" in the "Assessments" "block"
    And I should not see "isgroup" in the "Assessments" "block"
    And "Project report" "text" should appear before "Final exam" "text" in the "Assessments" "block"

  Scenario: Student does not see a hidden item
    Given the following "grade items" exist:
      | itemname    | course | grademax | hidden |
      | Secret test | C1     | 10       | 1      |
    And I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Quiz 1" in the "Assessments" "block"
    And I should not see "Secret test"
    And I should not see "Hidden from students"

  @javascript
  Scenario: Teacher sees hidden items labelled and the warning when weights do not add up
    # Extra credit, so the other weights stay 10, 40 and 50.
    Given the following "grade items" exist:
      | itemname    | course | grademax | hidden | aggregationcoef |
      | Secret test | C1     | 10       | 1      | 1               |
    And I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    Then the following should exist in the "Assessments" table:
      | Assessment                       | Weight       |
      | Secret test Hidden from students | Extra credit |
      | Final exam                       | 50%          |
    And I should not see "not 100%"
    When I configure the "Assessments" block
    And I set the field "Items to leave out" to "Final exam"
    And I press "Save changes"
    Then I should see "The weights shown add up to 50%, not 100%. Check Gradebook setup." in the "Assessments" "block"

  @javascript
  Scenario: Teacher leaves an item out
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    When I configure the "Assessments" block
    And I set the field "Items to leave out" to "Project report"
    And I press "Save changes"
    And I log out
    And I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Quiz 1" in the "Assessments" "block"
    And I should not see "Project report" in the "Assessments" "block"

  Scenario: Student sees nothing in an empty course; teacher sees the empty message
    Given I log in as "teacher1"
    And I am on "Course 2" course homepage with editing mode on
    And I add the "Assessment summary" block
    Then I should see "No graded items in this course yet." in the "Assessments" "block"
    And I log out
    When I log in as "student1"
    And I am on "Course 2" course homepage
    Then "Assessments" "block" should not exist

  @javascript
  Scenario: The table fits the block drawer on a desktop screen
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    And I change window size to "1366x768"
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Project report" in the "Assessments" "block"
    And the assessment summary table should fit inside its block
