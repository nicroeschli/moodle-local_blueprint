@local @local_blueprint
Feature: Courses pull their blueprint
  In order to run a training from a maintained blueprint
  As a manager
  I need a course to take the blueprint's content when I pull it, after a preview

  Background:
    Given the following "courses" exist:
      | fullname  | shortname | numsections | startdate   |
      | Blueprint | BP        | 1           | 0           |
      | Run 1     | RUN1      | 0           | ##+1 week## |
    And the following "activities" exist:
      | activity | course | section | name    | content                   |
      | page     | BP     | 1       | Welcome | Content of the blueprint. |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
      | manager1 | Manager   | One      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | RUN1   | student |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the course "RUN1" is linked to the blueprint "BP"

  Scenario: A manager reviews and pulls, participants see the content
    Given I log in as "manager1"
    And I am on the blueprint page of course "RUN1"
    And I should see "Not pulled yet"
    And I should see "Welcome"
    When I press "Pull now"
    Then I should see "Up to date"
    And I should see "Nothing to pull"
    And I am on the "RUN1" "Course" page logged in as "student1"
    And I click on "Welcome" "link" in the "region-main" "region"
    And I should see "Content of the blueprint."

  Scenario: The Course blueprints page lists the blueprint with its courses
    Given I log in as "admin"
    When I navigate to "Courses > Course blueprints" in site administration
    Then I should see "Blueprint" in the "region-main" "region"
    And I should see "Run 1" in the "region-main" "region"
    And I should see "Not pulled yet" in the "region-main" "region"

  Scenario: An administrator links another course on the Course blueprints page
    Given the following "courses" exist:
      | fullname | shortname | numsections | startdate   |
      | Run 2    | RUN2      | 0           | ##+1 week## |
    And I log in as "admin"
    And I navigate to "Courses > Course blueprints" in site administration
    When I set the following fields to these values:
      | Blueprint course (short name)              | BP   |
      | Course that takes the content (short name) | RUN2 |
    And I press "Link"
    Then I should see "Run 2 is linked to Blueprint"
    And I should see "Not pulled yet"

  Scenario: A locked course cannot pull
    Given I log in as "manager1"
    And I am on the blueprint page of course "RUN1"
    When I press "Lock now"
    Then I should see "Locked by hand."
    And "Pull now" "button" should not exist

  Scenario: A quiz of the blueprint comes with its questions
    Given the following "activities" exist:
      | activity | course | section | name        | idnumber |
      | quiz     | BP     | 1       | Final check | quiz1    |
    And the following "question categories" exist:
      | contextlevel    | reference | name           |
      | Activity module | quiz1     | Quiz questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext     |
      | Quiz questions   | truefalse | Sky  | Is the sky blue? |
    And quiz "Final check" contains the following questions:
      | question | page |
      | Sky      | 1    |
    And I log in as "manager1"
    And I am on the blueprint page of course "RUN1"
    And I should see "Final check"
    When I press "Pull now"
    Then I should see "Up to date"
    And I should see "Nothing to pull"
    And I am on the "RUN1" "Course" page logged in as "student1"
    And I click on "Final check" "link" in the "region-main" "region"
    And I press "Attempt quiz"
    And I should see "Is the sky blue?"
