Feature: What the owner says about laps

  Background:
    Given the lake "Mirror Lake", 11 km around
    And these rides:
      | id   | name       | started              | minutes | km | goes                    |
      | one  | Around it  | 2026-05-01T07:00:00Z | 40      | 12 | around the lake         |
      | two  | Once more  | 2026-06-01T07:00:00Z | 35      | 12 | around the lake         |
      | half | One half   | 2026-07-01T07:00:00Z | 20      | 6  | halfway around the lake |
      | rest | The rest   | 2026-07-08T07:00:00Z | 20      | 6  | around the other half   |
      | hand | By memory  | 2026-08-01T07:00:00Z | 40      | 12 | nobody knows where      |
    And the owner opened the lake "Mirror Lake"

  Rule: The owner knows what was a lap

    Scenario: One that was none, and was one after all
      When the owner says "Once more" was no lap
      And the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "Around it", and "Once more" left out
      And the fastest lap is "Around it"
      When the owner says "Once more" was a lap
      And the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "Around it, Once more", and "" left out

    Scenario: While the services are down, too
      Given the activities are out of reach
      When the owner says "Once more" was no lap
      Then the laps that are kept are "Around it, not Once more"

    Scenario: One the hub did not find, its rides in the order they were ridden
      When the owner adds a lap of "The rest, One half"
      And the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "Around it, Once more, One half", and "" left out
      And the laps that are kept are "Around it, Once more, One half + The rest"
      And the lap "One half" was added by hand

    Scenario: Added although the owner had said no to exactly that one
      Given the owner says "Once more" was no lap
      And the owner says "Once more" is no record because of "A gap"
      When the owner adds a lap of "Once more"
      Then the laps that are kept are "Around it, Once more"
      And the lap "Once more" is no record because of "A gap"

    Scenario: A ride of one that was left out is part of another one
      Given the owner says "Once more" was no lap
      When the owner adds a lap of "Once more, One half"
      Then the laps that are kept are "Around it, Once more + One half, not Once more"
      When the owner says the lap of only "Once more" was one after all
      Then it is refused: "isLap" is ALREADY_IN_LAP

    Scenario: A ride of one that lost another ride
      Given the owner adds a lap of "One half, The rest"
      And the hub no longer has "The rest"
      And these rides:
        | id    | name      | started              | minutes | km | goes                  |
        | again | Came back | 2026-07-08T07:00:00Z | 20      | 6  | around the other half |
      When the owner adds a lap of "One half, Came back"
      Then the laps that are kept are "Around it, Once more, One half + Came back, not One half + one that is gone"

    Scenario Outline: What can't be a lap
      When the owner adds a lap of "<rides>"
      Then it is refused: "activityIds" is <why>
      And the laps that are kept are "Around it, Once more"

      Examples:
        | rides               | why            |
        |                     | NOT_FOUND      |
        | One half, Nothing   | NOT_FOUND      |
        | By memory           | NO_ROUTE       |
        | Once more           | ALREADY_IN_LAP |
        | Once more, One half | ALREADY_IN_LAP |

    Scenario: Not without the activities
      Given the activities are out of reach
      When the owner adds a lap of "One half"
      Then it did not work
      And the laps that are kept are "Around it, Once more"

  Rule: The owner knows what a lap is called, and why one is no record

    Scenario: A title
      When the owner calls the lap "Around it" "In the fog"
      And the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "In the fog, Once more", and "" left out
      When the owner calls the lap "Around it" ""
      And the owner opens the lake "Mirror Lake"
      Then the owner sees the laps "Around it, Once more", and "" left out

    Scenario: A reason
      When the owner says "Once more" is no record because of "A gap"
      And the owner opens the lake "Mirror Lake"
      Then the fastest lap is "Around it"
      And the lap "Once more" is no record because of "A gap"
      When the owner says "Once more" is no record because of ""
      And the owner opens the lake "Mirror Lake"
      Then the fastest lap is "Once more"

    Scenario Outline: What is too long
      When the owner writes a whole book as the <what> of "Around it"
      Then it is refused: "<field>" is TOO_LONG

      Examples:
        | what   | field             |
        | title  | title             |
        | reason | notFastestBecause |

    Scenario: No such lap, no such lake
      When the owner says a lap that is not there was none
      Then it is refused: "lapId" is NOT_FOUND
      When the owner says a lap around a lake that is not there was none
      Then there is no such lake
      When the owner adds a lap around a lake that is not there
      Then there is no such lake

  Rule: The owner chooses the photos of a lap

    Background:
      Given these photos:
        | id     | taken                |
        | early  | 2026-04-30T22:59:00Z |
        | start  | 2026-04-30T23:00:00Z |
        | bridge | 2026-05-01T07:20:00Z |
        | end    | 2026-05-01T22:59:00Z |
        | late   | 2026-05-01T23:01:00Z |

    Scenario: In the order they were taken, their large pictures asked for
      When the owner chooses "end, start" of the lap "Around it"
      And the owner opens the lake "Mirror Lake" with its photos
      Then the lap "Around it" shows "start, end"
      And large pictures of "start, end" are asked for

    Scenario Outline: Only from its day, by the clocks at the lake
      When the owner chooses "bridge, <photo>" of the lap "Around it"
      Then it is refused: "photoIds" is NOT_OF_LAP

      Examples:
        | photo   |
        | early   |
        | late    |
        | nothing |

    Scenario: It went on past midnight, as its recording says
      Given the recording of the lap "Around it" ended at "2026-05-01T23:10:00Z"
      When the owner chooses "late" of the lap "Around it"
      And the owner opens the lake "Mirror Lake" with its photos
      Then the lap "Around it" shows "late"

    Scenario: From the nights between the rides, too
      Given the owner adds a lap of "One half, The rest"
      And these photos:
        | id    | taken                |
        | night | 2026-07-03T23:00:00Z |
      When the owner chooses "night" of the lap "One half"
      And the owner opens the lake "Mirror Lake" with its photos
      Then the lap "One half" shows "night"

    Scenario: Some are taken away while the services are down
      Given the owner chooses "start, end" of the lap "Around it"
      And the activities are out of reach
      And the photos are out of reach
      When the owner chooses "end" of the lap "Around it"
      Then the photos kept of "Around it" are "end"
      When the owner chooses "" of the lap "Around it"
      Then the photos kept of "Around it" are ""

    Scenario: Not one more without them
      Given the photos are out of reach
      When the owner chooses "start" of the lap "Around it"
      Then it did not work
      And the photos kept of "Around it" are ""

    Scenario: A ride that is gone
      Given the hub no longer has "Around it"
      When the owner chooses "start" of the lap that had it
      Then it is refused: "lapId" is NOT_FOUND

    Scenario: No such lap, no such lake
      When the owner chooses photos of a lap that is not there
      Then it is refused: "lapId" is NOT_FOUND
      When the owner chooses photos of a lap around a lake that is not there
      Then there is no such lake
