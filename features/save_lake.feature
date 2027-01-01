Feature: Putting a lake on the list, changing it, and taking it off

  Background:
    Given the lake file "mirror.gpx"
    And these rides:
      | id  | name      | started              | minutes | km | goes            |
      | one | Around it | 2026-05-01T07:00:00Z | 40      | 12 | around the lake |
      | two | Once more | 2026-06-01T07:00:00Z | 35      | 12 | around the lake |

  Rule: A new lake comes with its laps

    Scenario: From a file with its water and a way around it
      When the owner puts in the lake "Mirror Lake", 11 km around, from "mirror.gpx"
      Then the laps that are kept are "Around it, Once more"
      And the lake has the water of "mirror.gpx" and the way suggested there
      And it has no page of its own, no text and no place to visit

    Scenario Outline: What it needs
      When the owner puts in a lake without its <what>
      Then it is refused: "<field>" is MISSING
      And there are no lakes

      Examples:
        | what      | field      |
        | name      | name       |
        | length    | loopMeters |
        | time zone | timeZone   |
        | file      | fileId     |

    Scenario Outline: What can't be its file
      Given the lake file "odd.gpx" with <what>
      When the owner puts in the lake "Mirror Lake", 11 km around, from "odd.gpx"
      Then it is refused: "fileId" is <why>
      And there are no lakes

      Examples:
        | what                            | why        |
        | no GPX in it                    | NO_GPX     |
        | only a way                      | NO_SHORE   |
        | a shore that is not closed      | NOT_CLOSED |
        | a shore that is there and back  | NOT_CLOSED |
        | a shore along one way and back  | INVALID    |
        | a shore of one place only       | INVALID    |
        | a shore around a puddle as well | INVALID    |
        | a shore that is not on earth    | INVALID    |

    Scenario: Nothing is put in while its laps can't be looked for
      Given the activities are out of reach
      When the owner puts in the lake "Mirror Lake", 11 km around, from "mirror.gpx"
      Then it did not work
      And there are no lakes

  Rule: What is left out stays

    Background:
      Given the owner puts in the lake "Mirror Lake", 11 km around, from "mirror.gpx"

    Scenario: Its text, its page and its place to visit, without asking for the activities
      Given the activities are out of reach
      When the owner says the lake is the place "spot-1", has a page, and about it "Once around the water"
      Then the lake is the place "spot-1", has a page, and about it stands "Once around the water"
      And the laps that are kept are "Around it, Once more"
      When the owner calls the lake "Golden Lake"
      Then the lake is the place "spot-1", has a page, and about it stands "Once around the water"
      When the owner takes the text about the lake away
      Then the lake is the place "spot-1", has a page, and about it stands ""

    Scenario Outline: What can't be
      When the owner changes the lake's <what>
      Then it is refused: "<field>" is <why>

      Examples:
        | what                       | field      | why      |
        | name to nothing            | name       | INVALID  |
        | length to nothing          | loopMeters | INVALID  |
        | length to around the world | loopMeters | INVALID  |
        | time zone to nowhere       | timeZone   | INVALID  |
        | text to a whole book       | text       | TOO_LONG |
        | place to visit to nothing  | spotId     | INVALID  |

    Scenario: No such lake
      When the owner changes a lake that is not there
      Then there is no such lake

    Scenario: Without a page of its own it is not on the site
      Given the lake has a page, and it is on the site
      When the owner says the lake has no page
      Then the lake is not on the site

  Rule: With another loop its laps are found anew

    Background:
      Given the owner puts in the lake "Mirror Lake", 11 km around, from "mirror.gpx"
      And the file of another lake "elsewhere.gpx"

    Scenario: Those nobody touched
      When the owner draws "Mirror Lake" from "elsewhere.gpx"
      Then the laps that are kept are ""
      When the owner draws "Mirror Lake" from "mirror.gpx"
      Then the laps that are kept are "Around it, Once more"

    Scenario Outline: What the owner said stays
      Given the owner <said>
      When the owner draws "Mirror Lake" from "elsewhere.gpx"
      Then the laps that are kept are "<kept>"

      Examples:
        | said                                                | kept          |
        | says "Around it" was no lap                         | not Around it |
        | calls the lap "Around it" "In the fog"              | Around it     |
        | says "Around it" is no record because of "A gap"    | Around it     |

    Scenario: Another length, another time zone
      When the owner says the way around "Mirror Lake" is 40 km long
      Then the laps that are kept are ""
      When the owner says the way around "Mirror Lake" is 12 km long, by the clocks of "Europe/Paris"
      Then the laps that are kept are "Around it, Once more"

    Scenario: The same loop once more
      Given the owner says "Around it" was no lap
      And the owner says "Around it" was a lap
      When the owner draws "Mirror Lake" from "mirror.gpx"
      Then the laps that are kept are "Around it, Once more"

    Scenario: Nothing changes while the activities can't be had
      Given the activities are out of reach
      When the owner draws "Mirror Lake" from "elsewhere.gpx"
      Then it did not work
      And the lake has the water of "mirror.gpx" and the way suggested there
      And the laps that are kept are "Around it, Once more"

  Rule: A lake is taken off the list with all that was said about it

    Scenario: Taken off
      Given the owner puts in the lake "Mirror Lake", 11 km around, from "mirror.gpx"
      When the owner removes "Mirror Lake"
      Then there are no lakes

    Scenario: One that is not there
      When the owner removes a lake that is not there
      Then there is no such lake
