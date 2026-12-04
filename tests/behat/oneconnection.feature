@mod @mod_quiz @quizaccess @quizaccess_oneconnection
Feature: Block concurrent connections to a quiz attempt
  In order to keep an exam attempt on the device it was started on
  As a teacher
  I need quiz attempts to be bound to one session and to be able to allow a change in connection

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
      | student2 | Student   | 2        | student2@example.com |
      | student3 | Student   | 3        | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext   |
      | Test questions   | truefalse | TF1  | First question |
    And the following "activities" exist:
      | activity | course | section | name   | idnumber | oneconnectionenabled |
      | quiz     | C1     | 1       | Quiz 1 | quiz1    | 1                    |
      | quiz     | C1     | 1       | Quiz 2 | quiz2    | 0                    |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And quiz "Quiz 2" contains the following questions:
      | question | page |
      | TF1      | 1    |

  Scenario: A teacher enables the rule in the quiz settings
    Given I am on the "Quiz 2" "quiz activity" page logged in as "teacher1"
    And I should not see "any connections to this quiz using other computers or browser sessions will be blocked"
    And I should not see "Allow connection changes"
    When I am on the "Quiz 2" "quiz activity editing" page
    And I set the field "Block concurrent connections" to "1"
    And I press "Save and display"
    Then I should see "any connections to this quiz using other computers or browser sessions will be blocked"
    And I should see "Allow connection changes"

  Scenario: A student does not see the link to the page for allowing connection changes
    When I am on the "Quiz 1" "quiz activity" page logged in as "student1"
    Then I should see "any connections to this quiz using other computers or browser sessions will be blocked"
    And I should not see "Allow connection changes"

  Scenario: An attempt is blocked in another session until a teacher allows the change in connection
    Given I am on the "Quiz 1" "quiz activity" page logged in as "student1"
    And I press "Attempt quiz"
    And I should see "First question"
    And I log out
    # A new login is a new session, which the rule treats as another connection.
    When I log in as "student1"
    Then my attempt at quiz "Quiz 1" should be blocked by the one connection rule
    And I log out
    And I am on the "Quiz 1" "quiz activity" page logged in as "teacher1"
    And I follow "Allow connection changes"
    And I should see "In progress" in the "Student 1" "table_row"
    And I click on "Allow change" "link" in the "Student 1" "table_row"
    And I should see "Connection change allowed for 1 attempt(s)."
    And I should see "(by Teacher 1)" in the "Student 1" "table_row"
    And I log out
    And I am on the "Quiz 1" "quiz activity" page logged in as "student1"
    And I press "Continue your attempt"
    And I should see "First question"
    And I should not see "You are trying to access this quiz attempt from a different device or browser"

  Scenario: An attempt in a quiz without the rule can be continued in another session
    Given I am on the "Quiz 2" "quiz activity" page logged in as "student1"
    And I press "Attempt quiz"
    And I should see "First question"
    And I log out
    When I am on the "Quiz 2" "quiz activity" page logged in as "student1"
    And I press "Continue your attempt"
    Then I should see "First question"

  Scenario: The list of attempts can be filtered
    Given user "student1" has started an attempt at quiz "Quiz 1"
    And user "student2" has attempted "Quiz 1" with responses:
      | slot | response |
      | 1    | True     |
    When I am on the "Quiz 1" "quiz activity" page logged in as "teacher1"
    And I follow "Allow connection changes"
    Then I should see "In progress" in the "Student 1" "table_row"
    And I should see "Allow change" in the "Student 1" "table_row"
    And I should see "Finished" in the "Student 2" "table_row"
    And I should see "Not possible" in the "Student 2" "table_row"
    And I should not see "Student 3"
    And I set the field "Attempts from" to "Enrolled users who do not have a quiz attempt"
    And I press "Show report"
    And I should see "Not possible" in the "Student 3" "table_row"
    And I should not see "Student 1"
    And I should not see "Student 2"
    And I set the field "Attempts from" to "Enrolled users who have a quiz attempt"
    And I set the field "Finished" to "0"
    And I press "Show report"
    And I should see "Student 1"
    And I should not see "Student 2"

  Scenario: The list of attempts can be downloaded
    Given user "student1" has started an attempt at quiz "Quiz 1"
    And user "student2" has attempted "Quiz 1" with responses:
      | slot | response |
      | 1    | True     |
    When I am on the "Quiz 1" "quiz activity" page logged in as "teacher1"
    And I follow "Allow connection changes"
    Then the "Download" button of the list of attempts should download a file that:
      | Contains text | "First name Last name","Email address","Attempt status","Change in connection","Change allowed" |
      | Contains text | "Student 1",student1@example.com,"In progress","Allow change",                                  |
      | Contains text | "Student 2",student2@example.com,Finished,"Not possible",                                       |
    And I set the field "Download table data as" to "Microsoft Excel (.xlsx)"
    And the "Download" button of the list of attempts should download a file that:
      | Contains file in zip | xl/worksheets/sheet1.xml |

  @javascript
  Scenario: A teacher allows a change in connection for several attempts at once
    Given user "student1" has started an attempt at quiz "Quiz 1"
    And user "student2" has started an attempt at quiz "Quiz 1"
    When I am on the "Quiz 1" "quiz activity" page logged in as "teacher1"
    And I follow "Allow connection changes"
    And I click on "input[name='attemptid[]']" "css_element" in the "Student 1" "table_row"
    And I click on "input[name='attemptid[]']" "css_element" in the "Student 2" "table_row"
    And I press "Allow connection change for selected attempts"
    Then I should see "Connection change allowed for 2 attempt(s)."
    And I should see "(by Teacher 1)" in the "Student 1" "table_row"
    And I should see "(by Teacher 1)" in the "Student 2" "table_row"
