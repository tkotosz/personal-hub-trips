Feature: The list of the lakes on the owner's site

  The list says of every lake whether it was ridden around, and how often. It has a switch of its own.

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And the lake "Lantern Lake", 40 km around
    And the lake "Mirror Lake", 11 km around
    And these rides were recorded:
      | name       | started              | ended                | km |
      | Spring lap | 2026-05-01T07:00:00Z | 2026-05-01T07:40:00Z | 12 |
      | Fog lap    | 2026-10-03T07:00:00Z | 2026-10-03T07:35:00Z | 13 |
    And "Spring lap" was a lap around "Mirror Lake"
    And "Fog lap" was a lap around "Mirror Lake"

  Rule: It is there only while the owner shows it

    Scenario: The switch
      When the owner calls the list "Lakes of Northland"
      Then the list of the lakes does not have to be renewed
      And visitors see no list of lakes
      When the owner shows the list "Lakes of Northland" on the site
      Then visitors see no list of lakes
      When the list of the lakes is renewed
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 2"
      And visitors find no lakes
      When the owner calls the list "Lakes of Northland"
      Then visitors see no list of lakes

    Scenario: Off and on again
      Given the list "Lakes of Northland" is on the site
      When the owner calls the list "Lakes of Northland"
      And the owner shows the list "Lakes of Northland" on the site
      Then visitors see no list of lakes

    Scenario: There are no lakes
      Given the list "Lakes of Northland" is on the site
      When the owner removes the lake "Mirror Lake"
      And the owner removes the lake "Lantern Lake"
      Then visitors see no list of lakes

    Scenario Outline: What the list can't be called
      When the owner shows the list "<title>" on the site, with the line "<line>"
      Then it is refused: "<field>" is <code>
      And visitors see no list of lakes
      And the list of the lakes does not have to be renewed

      Examples:
        | title              | line         | field | code     |
        |                    | Ten of them  | title | INVALID  |
        | Lakes of Northland | (too long)   | text  | TOO_LONG |

  Rule: It counts only laps visitors may see

    Scenario: A lap of yesterday
      Given these rides were recorded:
        | name     | started              | ended                | km |
        | Long lap | 2026-12-15T07:00:00Z | 2026-12-15T09:00:00Z | 41 |
      And "Long lap" was a lap around "Lantern Lake"
      When the list "Lakes of Northland" is on the site
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 2"
      And the list says nothing of "2026-12-15", "41000" or "way of Long lap"
      Given it is "2026-12-17T00:00:00Z"
      When the list of the lakes is renewed
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 1, Mirror Lake 2"

    Scenario: A lap with a ride that is kept off the site
      Given "Fog lap" is kept off the site
      When the list "Lakes of Northland" is on the site
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 1"
      And the list says nothing of "2026-10-03", "13000" or "2100"

    Scenario: Kept off the site later
      Given the list "Lakes of Northland" is on the site
      And "Fog lap" is kept off the site
      Then the list of the lakes does not have to be renewed
      When an hour has passed
      And the list of the lakes is renewed
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 1"

  Rule: It leads to a page only when somebody can open it

    Scenario: The page is put on and taken off
      Given the list "Lakes of Northland" is on the site
      Then the list leads to no page
      When the owner puts "Mirror Lake" on the site
      Then the list leads to "around-mirror-lake"
      When the owner takes "Mirror Lake" off the site
      Then the list leads to no page

    Scenario: The only laps are taken away
      Given the list "Lakes of Northland" is on the site
      And the owner puts "Mirror Lake" on the site
      And the other services are out of reach
      When the owner says "Not a lap" of "Fog lap"
      And the owner says "Not a lap" of "Spring lap"
      Then the list leads to no page
      And visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 0"

  Rule: What the owner takes away is gone at once, also while other services are down

    Background:
      Given the list "Lakes of Northland" is on the site
      And the other services are out of reach

    Scenario: A lap
      When the owner says "Not a lap" of "Fog lap"
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 1"
      And the list says nothing of "2026-10-03", "13000" or "2100"

    Scenario: A lake
      When the owner removes the lake "Mirror Lake"
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0"

    Scenario: Another title
      When the owner shows the list "Lakes up north" on the site
      Then visitors see the list "Lakes up north" with "Lantern Lake 0, Mirror Lake 2"

    Scenario: The list
      When the owner calls the list "Lakes of Northland"
      Then visitors see no list of lakes

  Rule: What the owner takes away while the worker makes a copy does not come back with it

    Background:
      Given the list "Lakes of Northland" is on the site
      And an hour has passed

    Scenario: A lap
      Given while the services answer, the owner says "Not a lap" of "Fog lap"
      When the list of the lakes is renewed
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0, Mirror Lake 1"

    Scenario: A lake
      Given while the services answer, the owner removes the lake "Mirror Lake"
      When the list of the lakes is renewed
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 0"

    Scenario: The list
      Given while the services answer, the owner calls the list "Lakes of Northland"
      When the list of the lakes is renewed
      Then visitors see no list of lakes

  Rule: It follows the lakes

    Scenario: Another lap, and another lake
      Given the list "Lakes of Northland" is on the site
      Then the list of the lakes does not have to be renewed
      When the owner adds "Fog lap" as a lap around "Lantern Lake"
      And the owner adds the lake "Owl Lake", 20 km around
      Then visitors see the list "Lakes of Northland" with "Lantern Lake 1, Owl Lake 0, Mirror Lake 2"
      When the list of the lakes is renewed
      Then the list of the lakes does not have to be renewed
