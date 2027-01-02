Feature: Sharing what is planned

  Who has the address of a shared trip sees its plan as the owner does, without what is only the owner's.

  Background:
    Given the trip "Silver Coast" from 2027-05-01 to 2027-05-02 in "Europe/London"
    And this is planned for the trip:
      | summary    | "From the gate to the mill"                                |
      | todos      | [{"what": "Book the ferry", "isHard": true}]               |
      | daysOff    | [1]                                                        |
      | open       | [{"what": "Which bridge?"}]                                |
      | leftBehind | ["An older idea"]                                          |
    And this is planned for day 1:
      | kind   | "RIDE"                                                   |
      | title  | "To the mill"                                            |
      | route  | {"fileName": "mill.gpx", "gpx": "GPX 0-10"}              |
      | sights | [{"name": "The mill", "picture": "a picture of a mill"}] |

  Rule: Guests see the plan, and nothing that is only the owner's

    Scenario: A trip that is planned
      When the owner shares the trip
      Then guests read the plan "From the gate to the mill" with "To the mill" on day 1
      And guests read that "Book the ferry" is not done
      And guests do not read "Which bridge?" or "An older idea"
      And guests are not told about days off

    Scenario: The file of a day
      When the owner shares the trip
      Then guests get the ride of 0-10 km as the file of day 1

    Scenario: The pictures of the sights
      When the owner shares the trip
      Then guests see a picture of "The mill" on day 1

    Scenario: Nothing is planned
      Given the trip "Lantern Hills" from 2027-06-01 to 2027-06-02 in "Europe/London"
      When the owner shares the trip
      Then guests read no plan

  Rule: Of the files of the whole trip guests get those that are GPX

    Scenario: One that is a way, and an older plan
      Given the files "whole.gpx, older-plan.html" are in the hub
      And this is planned for the trip:
        | files | [{"fileId": "whole.gpx", "name": "The whole way"}, {"fileId": "older-plan.html", "name": "The older plan"}] |
      When the owner shares the trip
      Then guests get these files of the plan: "The whole way"

  Rule: Guests see a change of the plan as soon as the copies are renewed

    Scenario: The plan as a whole
      Given the owner shares the trip
      When the owner changes the plan:
        | summary | "From the gate to the sea" |
      And the shared trips are renewed
      Then guests read the plan "From the gate to the sea" with "To the mill" on day 1

    Scenario: A day
      Given the owner shares the trip
      When the owner saves day 1:
        | kind  | "RIDE"          |
        | title | "Past the mill" |
      And the shared trips are renewed
      Then guests read the plan "From the gate to the mill" with "Past the mill" on day 1

    Scenario: Something is done
      Given the owner shares the trip
      When the owner says "Book the ferry" is done
      And the shared trips are renewed
      Then guests read that "Book the ferry" is done

  Rule: When the trip is over, what was done takes the place of the plan

    Scenario: It was done
      Given these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T09:00:00Z | 120     | 40 |
      And the trip "Lantern Hills" from 2026-05-01 to 2026-05-01 in "Europe/London"
      And this is planned for day 1:
        | kind  | "RIDE"           |
        | title | "To the lantern" |
      When the owner shares the trip
      Then guests see the trip "Lantern Hills" with "Coast road"
      And guests read no plan

    Scenario: Nothing was done
      Given the trip "Lantern Hills" from 2026-05-01 to 2026-05-01 in "Europe/London"
      And this is planned for the trip:
        | summary | "Up and down" |
      And this is planned for day 1:
        | kind  | "RIDE"           |
        | title | "To the lantern" |
      When the owner shares the trip
      Then guests read the plan "Up and down" with "To the lantern" on day 1

  Rule: When sharing ends, the files and the pictures are gone too

    Scenario: No longer shared
      Given the owner shares the trip
      Then guests get the ride of 0-10 km as the file of day 1
      When the owner stops sharing the trip
      Then guests can no longer have that file or the pictures
