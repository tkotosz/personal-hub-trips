Feature: The trips of a year

  Planned, under way and finished, with what their plans add up to. No other service is asked for it. Today is
  2026-06-15.

  Background:
    Given today is 2026-06-15

  Scenario: The trips with a day in it, the first one first
    Given the trip "Autumn" from 2026-09-01 to 2026-09-03 in "Europe/London"
    And this is planned for the trip:
      | sleep | "Tent" |
    And the trip "New Year" from 2025-12-30 to 2026-01-02 in "Europe/London"
    And the trip "Summer" from 2026-06-10 to 2026-06-15 in "Europe/London"
    And the trip "Next Year" from 2027-01-01 to 2027-01-02 in "Europe/London"
    When the owner opens the year 2026
    Then its trips are:
      | name     | state    | sleep   | rides | km | climb | lines |
      | New Year | finished | no plan | 0     | 0  | 0     |       |
      | Summer   | ongoing  | no plan | 0     | 0  | 0     |       |
      | Autumn   | planned  | Tent    | 0     | 0  | 0     |       |

  Scenario: Distances come from the version of each day that is chosen
    Given the trip "Autumn" from 2026-09-01 to 2026-09-03 in "Europe/London"
    And this is planned for day 1:
      | kind  | "RIDE"                                      |
      | route | {"fileName": "one.gpx", "gpx": "GPX 0-10"} |
    And this is planned for day 2:
      | kind     | "RIDE"                                                                                                       |
      | route    | {"fileName": "two.gpx", "gpx": "GPX 10-20"}                                                                |
      | versions | [{"name": "Short"}, {"name": "Long", "route": {"fileName": "long.gpx", "gpx": "GPX 10-40"}}] |
      | chosen   | 1                                                                                                            |
    And this is planned for day 3:
      | kind  | "TRAVEL"                                       |
      | route | {"distanceMeters": 2000, "climbMeters": 10} |
    When the owner opens the year 2026
    Then its trips are:
      | name   | state   | sleep | rides | km | climb | lines              |
      | Autumn | planned |       | 2     | 42 | 410   | 2 points, 2 points |
    When the owner chooses version 0 of day 2
    And the owner opens the year 2026
    Then its trips are:
      | name   | state   | sleep | rides | km | climb | lines              |
      | Autumn | planned |       | 2     | 22 | 210   | 2 points, 2 points |

  Scenario: Days the trip no longer has do not count
    Given the trip "Autumn" from 2026-09-01 to 2026-09-03 in "Europe/London"
    And this is planned for day 3:
      | kind  | "RIDE"                                      |
      | route | {"fileName": "one.gpx", "gpx": "GPX 0-10"} |
    When the owner lets the trip end on 2026-09-02
    And the owner opens the year 2026
    Then its trips are:
      | name   | state   | sleep | rides | km | climb | lines |
      | Autumn | planned |       | 0     | 0  | 0     |       |

  Scenario: The days off of a year
    When the owner opens the year 2026
    Then it is not said how many days off there are
    When the owner says they have 25 days off in 2026
    And the owner says they have 20 days off in 2026
    And the owner opens the year 2026
    Then there are 20 days off in it

  Scenario: More days off than a year has
    When the owner says they have 400 days off in 2026
    Then it is refused at:
      | where | code    |
      | days  | INVALID |
