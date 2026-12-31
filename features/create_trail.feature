Feature: Putting a trail in

  A trail is a long way done in many outings. Where it goes comes from a file: each track in it is a stage.

  Rule: A trail needs a name, how it is done, and a file with its stages

    Background:
      Given the file "way.gpx" with a trail of the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 10 |
        | 2      | Mill, Lake       | 10 |

    Scenario: A new trail
      When the owner puts in the trail "Silver Way" on foot from "way.gpx"
      And the owner opens the trail
      Then the trail is "Silver Way" and has 2 stages and 20 km
      And the trail is planned

    Scenario: A trail whose first stages are not there yet
      Given the file "late.gpx" with a trail of the stages:
        | number | name        | km |
        | 6      | Lake, Tower | 12 |
        | 7      | Tower, Sea  | 9  |
      When the owner puts in the trail "Late Way" by bike from "late.gpx"
      And the owner opens the trail
      Then the stages are "6 Lake, Tower; 7 Tower, Sea"

    Scenario: Stages without a number are counted
      Given the file "plain.gpx" with a trail of the stages:
        | number | name        | km |
        |        | Lake, Tower | 12 |
        |        | Tower, Sea  | 9  |
      When the owner puts in the trail "Plain Way" on foot from "plain.gpx"
      And the owner opens the trail
      Then the stages are "1 Lake, Tower; 2 Tower, Sea"

    Scenario Outline: What is no trail
      Given the file "<file>" with <content>
      When the owner puts in the trail "Silver Way" on foot from "<file>"
      Then it is refused: "fileId" is <why>

      Examples:
        | file        | content                              | why          |
        | text.gpx    | no GPX in it                         | NO_GPX       |
        | page.gpx    | XML of something else                | NO_GPX       |
        | half.gpx    | half of a trail, cut off             | NO_GPX       |
        | empty.gpx   | no tracks                            | NO_LINE      |
        | point.gpx   | a stage that goes nowhere            | NO_LINE      |
        | nameless.gpx| a stage without a name               | NO_NAME      |
        | flat.gpx    | a stage without heights              | NO_HEIGHTS   |
        | mixed.gpx   | stage 2 before stage 1               | NOT_IN_ORDER |

    Scenario: A file that is not there
      When the owner puts in the trail "Silver Way" on foot from "gone.gpx"
      Then it is refused: "fileId" is NOT_FOUND

    Scenario: No name
      When the owner puts in the trail " " on foot from "way.gpx"
      Then it is refused: "name" is INVALID
