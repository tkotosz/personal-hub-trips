Feature: The list of adventures

  Trips and trails are in one list, the latest first. Today is 2026-06-15.

  Background:
    Given today is 2026-06-15

  Scenario: Nothing yet
    When the owner opens the list of adventures
    Then there are no adventures

  Scenario: Trips by their days
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
    And the trip "Summer" from 2026-06-10 to 2026-06-15 in "Europe/London"
    And the trip "Autumn" from 2026-09-01 to 2026-09-03 in "Europe/London"
    When the owner opens the list of adventures
    Then the adventures are:
      | name         | from       | to         | state    |
      | Autumn       | 2026-09-01 | 2026-09-03 | planned  |
      | Summer       | 2026-06-10 | 2026-06-15 | ongoing  |
      | Silver Coast | 2026-05-01 | 2026-05-03 | finished |

  Scenario: Trails by what was done of them
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
    And the trail "Silver Way" on foot, with the stages:
      | number | name             | km |
      | 1      | North Gate, Mill | 10 |
      | 2      | Mill, Lake       | 10 |
    And these activities along the trail:
      | id  | name       | sport  | started              | from | to |
      | one | First walk | hiking | 2026-04-01T07:00:00Z | 0    | 10 |
      | two | Next walk  | hiking | 2026-06-01T07:00:00Z | 10   | 15 |
    And the owner says "First walk" is part of the trail
    And the owner says "Next walk" is part of the trail
    And the trail "New Way" on foot, with the stages:
      | number | name       | km |
      | 1      | Lake, Moor | 10 |
    When the owner opens the list of adventures
    Then the adventures are:
      | name         | from       | to         | state    | done        |
      | New Way      |            |            | planned  | 0 of 10 km  |
      | Silver Way   | 2026-04-01 | 2026-06-01 | ongoing  | 15 of 20 km |
      | Silver Coast | 2026-05-01 | 2026-05-03 | finished |             |
