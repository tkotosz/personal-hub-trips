Feature: What the owner's site says of trips that are still to come

  Only of those the owner lets it tell about, and only their name, sentence, month and length. Today is 2026-06-15.

  Background:
    Given today is 2026-06-15
    And the trip "Autumn" from 2026-09-10 to 2026-09-12 in "Europe/London"

  Scenario: Nothing until the owner says so
    Given this is planned for the trip:
      | summary | "From the gate to the mill" |
    Then visitors read no plans

  Scenario: The next one first, each with about how long it is
    Given this is planned for the trip:
      | summary  | "From the gate to the mill" |
      | isOnSite | true                        |
    And this is planned for day 1:
      | kind  | "RIDE"                                         |
      | route | {"distanceMeters": 94321, "climbMeters": 500} |
    And the trip "Summer" from 2026-07-01 to 2026-07-03 in "Europe/London"
    And this is planned for the trip:
      | isOnSite | true |
    Then visitors read these plans:
      | name   | summary                   | month   | km |
      | Summer |                           | 2026-07 | 0  |
      | Autumn | From the gate to the mill | 2026-09 | 90 |

  Scenario: It follows the trip and its plan
    Given this is planned for the trip:
      | isOnSite | true |
    When the owner calls the trip "Golden Autumn"
    Then visitors read these plans:
      | name          | summary | month   | km |
      | Golden Autumn |         | 2026-09 | 0  |
    When the owner changes the plan:
      | isOnSite | false |
    Then visitors read no plans

  Scenario: Until it begins, by its own clocks
    Given the trip "Island" from 2026-06-16 to 2026-06-17 in "Pacific/Auckland"
    And this is planned for the trip:
      | isOnSite | true |
    Then visitors read these plans:
      | name   | summary | month   | km |
      | Island |         | 2026-06 | 0  |
    When today is 2026-06-16
    Then visitors read no plans

  Scenario: Gone with the trip
    Given this is planned for the trip:
      | isOnSite | true |
    When the owner removes the trip
    Then visitors read no plans
