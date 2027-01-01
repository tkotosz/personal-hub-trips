Feature: The lakes worth riding around

  A list shows which lakes were ridden around, and a lake's page each of its laps. Names, times and distances are those the
  hub has now.

  Background:
    Given the lake "Mirror Lake", 11 km around
    And the lake "Lantern Lake", 40 km around
    And these activities:
      | id    | sport   | name         | started              | minutes | km | climb |
      | one   | cycling | Around it    | 2026-05-01T07:00:00Z | 40      | 12 | 50    |
      | two   | cycling | Once more    | 2026-06-01T07:00:00Z | 35      | 12 | 60    |
      | other | cycling | Into the fog | 2026-07-01T07:00:00Z | 50      | 13 | 90    |
    And "Around it" was a lap around "Mirror Lake"
    And "Once more" was a lap around "Mirror Lake"
    And the owner said that "Into the fog" was no lap around "Mirror Lake"

  Scenario: The list, the longest loop first
    When the owner opens the list of the lakes
    Then the owner sees the lakes "Lantern Lake 0, Mirror Lake 2"
    And the list is not on the site

  Scenario: The laps of one lake, and those the owner said were none
    When the owner opens the lake "Mirror Lake"
    Then the owner sees the laps "Around it, Once more", and "Into the fog" left out
    And the fastest lap is "Once more"

  Scenario: A lap with a ride that is gone is not counted
    Given the hub no longer has "Once more"
    When the owner opens the lake "Mirror Lake"
    Then the owner sees the laps "Around it", and "Into the fog" left out

  Scenario: Photos are asked for only when somebody wants them
    Given 3 photos were taken on "Around it", and the owner chose the first of them
    When the owner opens the lake "Mirror Lake"
    Then "Around it" has 0 photos, and nobody knows of how many
    When the owner opens the lake "Mirror Lake" with its photos
    Then "Around it" has 1 photo of 3

  Scenario: A lake that is not there
    When the owner opens the lake "Golden Lake"
    Then there is no such lake
