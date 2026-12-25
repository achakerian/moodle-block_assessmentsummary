# Behat scenarios for block_assessmentsummary.
#
# @package    block_assessmentsummary
# @copyright  2026 Aaron Chakerian
# @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
@block @block_assessmentsummary @javascript
Feature: The What-If calculator works out a course total from marks the student types
  In order to see how I am going
  As a student
  I need to type marks and see my course total so far

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | showactivitydates |
      | Course 1 | C1        | 1                 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name           | grade | duedate                |
      | assign   | C1     | Project report | 40    | ##1 May 2030 23:55##   |
      | assign   | C1     | Quiz 1         | 10    | ##1 March 2030 17:00## |
    And the following "grade items" exist:
      | itemname   | course | grademax |
      | Final exam | C1     | 50       |

  Scenario: Student types marks and sees the total
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Type a mark to see your total." in the "Assessments" "block"
    And I should see "An estimate only. Your unit guide and final results are the official record." in the "Assessments" "block"
    When I set the field "Mark for Quiz 1, as a percentage" to "85"
    And I set the field "Mark for Project report, as a percentage" to "70"
    Then I should see "Course total so far: 36.5 / 50 (73%)" in the "Assessments" "block"
    And I should see "Still to come: 50%" in the "Assessments" "block"
    When I set the field "Mark for Final exam, as a percentage" to "101"
    Then I should see "Enter a number from 0 to 100." in the "Assessments" "block"
    And I should see "Course total so far: 36.5 / 50 (73%)" in the "Assessments" "block"
    And I should see "Still to come: 50%" in the "Assessments" "block"
    When I set the field "Mark for Final exam, as a percentage" to "60"
    Then I should not see "Enter a number from 0 to 100."
    And I should see "Course total so far: 66.5 / 100 (66.5%)" in the "Assessments" "block"
    When I set the field "Mark for Final exam, as a percentage" to ""
    And I set the field "Mark for Quiz 1, as a percentage" to ""
    And I set the field "Mark for Project report, as a percentage" to ""
    Then I should see "Type a mark to see your total." in the "Assessments" "block"

  Scenario: Only extra credit typed keeps the prompt
    Given the following "grade items" exist:
      | itemname | course | grademax | aggregationcoef |
      | Bonus    | C1     | 5        | 1               |
    And I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    When I log in as "student1"
    And I am on "Course 1" course homepage
    And I set the field "Mark for Bonus, as a percentage" to "100"
    Then I should see "Type a mark to see your total." in the "Assessments" "block"
    And I should not see "Course total so far"
    When I set the field "Mark for Quiz 1, as a percentage" to "50"
    Then I should see "Course total so far:" in the "Assessments" "block"

  Scenario: No calculator when a weight is unknown
    Given the following "grade categories" exist:
      | fullname   | course | aggregation |
      | Mean group | C1     | 0           |
    And the following "grade items" exist:
      | itemname   | course | grademax | gradecategory |
      | Mean item  | C1     | 10       | Mean group    |
    And I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Quiz 1" in the "Assessments" "block"
    And "Mark for Quiz 1, as a percentage" "field" should not exist
    And I should not see "Type a mark to see your total."

  Scenario: Calculator hidden by setting
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    When I configure the "Assessments" block
    And I set the field "Show What-If calculator" to ""
    And I press "Save changes"
    And I log out
    And I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Quiz 1" in the "Assessments" "block"
    And "Mark for Quiz 1, as a percentage" "field" should not exist
    And I should not see "An estimate only."

  Scenario: Keyboard only
    Given I am on the "Course 1" "grades > gradebook setup" page logged in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add the "Assessment summary" block
    And I log out
    And I log in as "student1"
    And I am on "Course 1" course homepage
    # The assessment names are links, so they come between the boxes, in row order.
    When I press tab key in "Mark for Quiz 1, as a percentage" "field"
    Then the focused element is "Project report" "link" in the "Assessments" "block"
    When I press the tab key
    Then the focused element is "Mark for Project report, as a percentage" "field"
    When I press the tab key
    Then the focused element is "Mark for Final exam, as a percentage" "field"
