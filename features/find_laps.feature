Feature: Finding laps

  A ride around a lake is a lap around it without being asked about. It is found when the lakes are looked at.

  Background:
    Given the lake "Mirror Lake", 11 km around

  Rule: Whatever goes around is kept

    Scenario: A ride around the lake
      Given these rides:
        | id  | name        | started              | minutes | km | goes            |
        | one | Around it   | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
        | two | To the mill | 2026-05-02T07:00:00Z | 15      | 3  | along one side  |
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 1"
      And the laps that are kept are "Around it"

    Scenario: It is found once, and a new one is found the next time
      Given these rides:
        | id  | name      | started              | minutes | km | goes            |
        | one | Around it | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
      And the owner opens the lake "Mirror Lake"
      And these rides:
        | id  | name      | started              | minutes | km | goes            |
        | two | Once more | 2026-06-01T07:00:00Z | 35      | 12 | around the lake |
      When the owner opens the lake "Mirror Lake"
      And the owner opens the lake "Mirror Lake"
      Then the laps that are kept are "Around it, Once more"
      And the fastest lap is "Once more"

    Scenario: On two days, once the day after is over
      Given these rides:
        | id  | name     | started              | minutes | km | goes                    |
        | one | One half | 2026-05-01T07:00:00Z | 20      | 6  | halfway around the lake |
        | two | The rest | 2026-05-02T07:00:00Z | 20      | 6  | around the other half   |
      And it is "2026-05-03T20:00:00Z"
      When the owner opens the list of the lakes
      Then the laps that are kept are ""
      Given it is "2026-05-04T20:00:00Z"
      When the owner opens the list of the lakes
      Then the laps that are kept are "One half + The rest"

    Scenario: Walks do not count
      Given these rides:
        | id  | name | sport  | started              | minutes | km | goes            |
        | one | Walk | hiking | 2026-05-01T07:00:00Z | 180     | 12 | around the lake |
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 0"

  Rule: What the owner said is not changed

    Scenario: One they said was none is not found again
      Given these rides:
        | id  | name      | started              | minutes | km | goes            |
        | one | Around it | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
      And the owner said that "Around it" was no lap around "Mirror Lake"
      When the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "", and "Around it" left out
      And the laps that are kept are "not Around it"

  Rule: A lap that lost a ride holds none of its others back

    An activity that is removed and imported again comes back with another id.

    Background:
      Given these rides:
        | id  | name     | started              | minutes | km | goes                    |
        | one | One half | 2026-05-01T07:00:00Z | 20      | 6  | halfway around the lake |
        | two | The rest | 2026-05-02T07:00:00Z | 20      | 6  | around the other half   |
      And the owner opens the list of the lakes
      And the hub no longer has "The rest"

    Scenario: It is not shown, and stays
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 0"
      And the laps that are kept are "One half + one that is gone"

    Scenario: The ride comes back
      Given these rides:
        | id    | name      | started              | minutes | km | goes                  |
        | again | Once more | 2026-05-02T07:00:00Z | 20      | 6  | around the other half |
      When the owner opens the list of the lakes
      And the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 1"
      And the laps that are kept are "One half + Once more"

    Scenario: What the owner had said about it is kept with it
      Given the owner calls the lap "One half" "In two days"
      And these rides:
        | id    | name      | started              | minutes | km | goes                  |
        | again | Once more | 2026-05-02T07:00:00Z | 20      | 6  | around the other half |
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 1"
      And the laps that are kept are "One half + Once more, not One half + one that is gone"

    Scenario: One the owner said no to is not found with another ride
      Given the owner says "One half" was no lap
      And these rides:
        | id    | name      | started              | minutes | km | goes                  |
        | again | Once more | 2026-05-02T07:00:00Z | 20      | 6  | around the other half |
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 0"
      And the laps that are kept are "not One half + one that is gone"

  Rule: Nothing is found while the activities can't be had

    Scenario: The page says so
      Given these rides:
        | id  | name      | started              | minutes | km | goes            |
        | one | Around it | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
      And the activities are out of reach
      When the owner opens the list of the lakes
      Then it did not work
      And the laps that are kept are ""

  Rule: What happens while laps are looked for counts

    Background:
      Given these rides:
        | id  | name      | started              | minutes | km | goes            |
        | one | Around it | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
        | two | Once more | 2026-05-02T07:00:00Z | 40      | 12 | around the lake |

    Scenario: Somebody else found them
      Given the list of the lakes is opened while laps are looked for
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 2"
      And the laps that are kept are "Around it, Once more"

    Scenario: The owner added one with a ride that was found
      Given the owner adds a lap of "Around it, Once more" while laps are looked for
      When the owner opens the list of the lakes
      Then the laps that are kept are "Around it + Once more"

    Scenario: The owner gave the lake another outline
      Given the file of another lake "elsewhere.gpx"
      And the owner draws "Mirror Lake" from "elsewhere.gpx" while laps are looked for
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Mirror Lake 0"
      And the laps that are kept are ""

    Scenario: The owner said how long the way around really is
      Given the owner says the way around "Mirror Lake" is 40 km long while laps are looked for
      When the owner opens the list of the lakes
      Then the laps that are kept are ""

    Scenario: The owner removed the lake
      Given the owner removes "Mirror Lake" while laps are looked for
      When the owner opens the lake "Mirror Lake"
      Then there is no such lake

    Scenario: The owner removed one of several
      Given the lake "Lantern Lake", 40 km around
      And the owner removes "Mirror Lake" while laps are looked for
      When the owner opens the list of the lakes
      Then the owner sees the lakes "Lantern Lake 0"
