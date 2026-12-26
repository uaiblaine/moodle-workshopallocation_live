@mod @mod_workshop @workshopallocation @workshopallocation_live
Feature: Live allocation of workshop submissions
  In order to run the submission and the assessment phases together
  As a teacher
  I need submissions to get their reviewers as soon as they arrive

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course1  | c1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | c1     | student        |
      | student2 | c1     | student        |
      | teacher1 | c1     | editingteacher |
    And the following "activities" exist:
      | activity | name           | course | latesubmissions |
      | workshop | LiveWorkshop   | c1     | 1               |
      | workshop | StrictWorkshop | c1     | 0               |

  @javascript
  Scenario: The page of a submission finds something to assess
    Given I am on the "LiveWorkshop" "workshop activity" page logged in as teacher1
    And I edit assessment form in workshop "LiveWorkshop" as:
      | id_description__idx_0_editor | Aspect1 |
    And I am on the "LiveWorkshop" "workshop activity" page
    And I navigate to "Submissions allocation" in current page administration
    And I select "Live allocation" from the "jump" singleselect
    And I should not see "Give everyone something to assess"
    And I set the following fields to these values:
      | Enable live allocation | 1 |
      | numofreviews           | 1 |
    And I press "Save changes"
    And I should see "Live allocation enabled"
    And I change phase in workshop "LiveWorkshop" to "Assessment phase"
    When I am on the "LiveWorkshop" "workshop activity" page logged in as student1
    And I add a submission in workshop "LiveWorkshop" as:
      | Title              | First work   |
      | Submission content | Some content |
    Then I should see "Your work was saved on"
    And I should see "There is nothing for you to assess yet"
    And "Assess now" "link" should not exist
    And I am on the "LiveWorkshop" "workshop activity" page logged in as student2
    And I add a submission in workshop "LiveWorkshop" as:
      | Title              | Second work  |
      | Submission content | Some content |
    And I should see "Assess “First work”"
    And I click on "Assess now" "link"
    And I should see "Assessed submission"
    And I should see "First work"
    # The first participant was waiting, and is told.
    And I run all adhoc tasks
    And I am on the "LiveWorkshop" "workshop activity" page logged in as student1
    And I open the notification popover
    And I should see "Assess “Second work”: LiveWorkshop"

  Scenario: The settings page says that late submissions are needed
    Given I am on the "StrictWorkshop" "workshop activity" page logged in as teacher1
    And I click on "Submissions allocation" "link"
    When I select "Live allocation" from the "jump" singleselect
    Then I should see "only late submissions are accepted"
    And I should not see "Enable live allocation"
    And I follow "Workshop settings"
    And the field "Workshop name" matches value "StrictWorkshop"
