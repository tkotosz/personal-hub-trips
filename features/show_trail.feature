Feature: The page of a trail

  A page shows how far a trail is, what was done of it and what is ahead. How far is measured, never declared.

  Background:
    Given the trail "Silver Way" on foot, with the stages:
      | number | name             | km |
      | 1      | North Gate, Mill | 10 |
      | 2      | Mill, Lake       | 10 |
      | 3      | Lake, South Gate | 20 |

  Rule: The hub asks about activities that were on the trail, and only the owner says which are part of it

    Scenario: Half of its way on the trail makes it likely, a kilometer is enough to be asked about
      Given these activities along the trail:
        | id     | name        | sport   | started              | from | to   | away |
        | most   | First walk  | hiking  | 2026-05-01T07:00:00Z | 0    | 9    | 3    |
        | little | Long detour | hiking  | 2026-05-02T07:00:00Z | 9    | 12   | 9    |
        | cross  | Crossing    | walking | 2026-05-03T07:00:00Z | 9    | 9.3  | 5    |
        | later  | Second walk | running | 2026-05-04T07:00:00Z | 12   | 20   | 0    |
      When the owner opens the trail
      Then the owner is asked about "Second walk, First walk" as likely ones, and about "Long detour"
      And 75% of "First walk" was on the trail, 9 km of it
      And the trail is planned

    Scenario: A trail on foot is not done by bike
      Given these activities along the trail:
        | id   | name | sport        | started              | from | to |
        | ride | Ride | cycling      | 2026-05-01T07:00:00Z | 0    | 20 |
        | game | Game | virtual_ride | 2026-05-02T07:00:00Z | 0    | 20 |
      When the owner opens the trail
      Then the owner is asked about nothing

    Scenario: Yes and no are not asked again
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 9  |
        | two | Other walk | hiking | 2026-05-02T07:00:00Z | 0    | 9  |
      And the owner says "First walk" is part of the trail
      And the owner says "Other walk" is not part of the trail
      When the owner opens the trail
      Then the owner is asked about nothing
      And the outings are "First walk"
      And "Other walk" was declined

    Scenario: An activity that is gone
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 9  |
      And the owner says "First walk" is part of the trail
      And "First walk" is deleted
      When the owner opens the trail
      Then there are no outings
      And 0 km of the trail are done

    Scenario: The photos of an activity that is gone are no cover
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 9  |
      And the owner says "First walk" is part of the trail
      And 3 photos on "First walk", one every 5 minutes
      And the owner opened the trail
      And "First walk" is deleted
      When the owner opens the trail
      Then the trail has no cover

    Scenario: A trail by bike asks about rides
      Given the trail "Copper Way" by bike, with the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 20 |
      And these activities along the trail:
        | id   | name | sport        | started              | from | to |
        | walk | Walk | hiking       | 2026-05-01T07:00:00Z | 0    | 20 |
        | ride | Ride | cycling      | 2026-05-02T07:00:00Z | 0    | 20 |
        | tour | Tour | cycling      | 2026-05-03T07:00:00Z | 0    | 20 |
        | game | Game | virtual_ride | 2026-05-04T07:00:00Z | 0    | 20 |
      When the owner opens the trail
      Then the owner is asked about "Tour, Ride", all likely ones

  Rule: What an outing came by is done, and a stage is done from 80% on

    Scenario: A stage done in two outings
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 5  |
        | two | Next walk  | hiking | 2026-06-01T07:00:00Z | 5    | 12 |
      And the owner says "First walk" is part of the trail
      When the owner opens the trail
      Then no stage is done
      And 5 km of the trail are done
      And of stage 1 the first half is done
      When the owner says "Next walk" is part of the trail
      And the owner opens the trail
      Then the stages done are "1"
      And 12 km of the trail are done
      And the trail is ongoing

    Scenario: The same way twice counts once
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 5  |
        | two | Same walk  | hiking | 2026-06-01T07:00:00Z | 5    | 0  |
      And the owner says "First walk" is part of the trail
      And the owner says "Same walk" is part of the trail
      When the owner opens the trail
      Then 5 km of the trail are done

    Scenario: A stage that is done counts in full
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to   |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 1    | 9.5  |
      And the owner says "First walk" is part of the trail
      When the owner opens the trail
      Then the stages done are "1"
      And 10 km of the trail are done

    Scenario: All of it
      Given these activities along the trail:
        | id  | name     | sport  | started              | from | to |
        | all | The race | hiking | 2026-05-01T07:00:00Z | 0    | 40 |
      And the owner says "The race" is part of the trail
      When the owner opens the trail
      Then the stages done are "1, 2, 3"
      And 40 km of the trail are done
      And the trail is finished

    Scenario: An outing is on the stages it was about, not on one it only began or ended on
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to   |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 10.4 |
        | two | Next walk  | hiking | 2026-05-02T07:00:00Z | 8    | 22   |
        | few | Few steps  | hiking | 2026-05-03T07:00:00Z | 30   | 30.6 |
        | far | Both ways  | hiking | 2026-05-04T07:00:00Z | 7    | 14   |
      And the owner says "First walk" is part of the trail
      And the owner says "Next walk" is part of the trail
      And the owner says "Few steps" is part of the trail
      And the owner says "Both ways" is part of the trail
      When the owner opens the trail
      Then "First walk" was on the stages "1"
      And "Next walk" was on the stages "2"
      And "Few steps" was on the stages "3"
      And "Both ways" was on the stages "1, 2"

  Rule: A stamp counts once an outing came by, on the first day one did

    Scenario: Stamps
      Given the trail "Stamp Way" on foot, with the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 10 |
        | 2      | Mill, Lake       | 10 |
      And its stamps are at:
        | name       | km  | away |
        | Lake       | 20  | 0    |
        | Mill       | 10  | 0.1  |
        | North Gate | 0   | 0    |
        | Tower      | 5   | 0.5  |
      And these activities along the trail:
        | id  | name       | sport  | started              | from | to |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 11 |
        | two | Next walk  | hiking | 2026-06-01T07:00:00Z | 9    | 12 |
      And the owner says "First walk" is part of the trail
      And the owner says "Next walk" is part of the trail
      When the owner opens the trail
      Then the stamps are "North Gate 2026-05-01, Tower, Mill 2026-05-01, Lake"

  Rule: An outing shows its places, and photos as a day of a trip does

    Background:
      Given these activities along the trail:
        | id  | name       | sport  | started              | from | to | towns    | summits   |
        | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 10 | Milltown | Blue Hill |
      And the owner says "First walk" is part of the trail

    Scenario: Towns and summits
      When the owner opens the trail
      Then "First walk" reached "Milltown" and "Blue Hill"

    Scenario: The day of an outing is by the clocks of the trail
      Given these activities along the trail:
        | id   | name      | sport  | started              | from | to |
        | late | Late walk | hiking | 2026-05-01T23:30:00Z | 10   | 20 |
      And the owner says "Late walk" is part of the trail
      When the owner opens the trail
      Then "Late walk" was on 2026-05-02

    Scenario: Some photos are suggested
      Given 20 photos on "First walk", one every 5 minutes
      When the owner opens the trail
      Then "First walk" shows 6 of 20 photos
      And the trail has a cover

    Scenario: More photos came since
      Given 2 photos on "First walk", one every 5 minutes
      And the owner opened the trail
      And 18 photos on "First walk", one every 7 minutes
      When the owner opens the trail
      Then "First walk" shows 6 of 20 photos

    Scenario: Photos taken before and after are not of the outing
      Given a photo 10 minutes before "First walk"
      And a photo 10 minutes after "First walk"
      When the owner opens the trail
      Then "First walk" shows 0 of 0 photos
      And the trail has no cover

    Scenario: Where a photo was taken
      Given a photo on "First walk" after 60 minutes, at km 4
      And a photo on "First walk" after 70 minutes, 3 km away from the trail
      And a photo on "First walk" after 100 minutes that does not say where
      When the owner opens the trail
      Then the photos of "First walk" are at "km 4, away, km 5"
      And its recording was read once

  Rule: What is planned on the trail is part of it once it is done

    Background:
      Given today is 2026-04-20
      And the trip "Spring walk" from 2026-05-01 to 2026-05-02 in "Europe/London"
      And the trip is planned on the stages "1, 2" of the trail

    Scenario: Before, it stands on the page
      Given the trip "Lake ride" from 2026-04-25 to 2026-04-25 in "Europe/London"
      When the owner opens the trail
      Then these outings are planned:
        | name        | from       | to         | stages |
        | Spring walk | 2026-05-01 | 2026-05-02 | 1, 2   |
      And there are no outings

    Scenario: After, what was done on its days is an outing
      Given these activities along the trail:
        | id     | name          | sport   | started              | from | to  | away |
        | before | Evening walk  | hiking  | 2026-04-30T18:00:00Z | 0    | 5   | 0    |
        | first  | To the mill   | hiking  | 2026-04-30T23:30:00Z | 0    | 9   | 0    |
        | ride   | To the shop   | cycling | 2026-05-01T18:00:00Z | 9    | 12  | 0    |
        | stroll | Around the inn | walking | 2026-05-02T18:00:00Z | 9    | 9.3 | 2    |
        | second | To the lake   | hiking  | 2026-05-02T08:00:00Z | 9    | 20  | 0    |
      And today is 2026-05-03
      When the owner opens the trail
      Then the outings are "To the mill, To the lake"
      And "To the mill" was done on the trip "Spring walk"
      And the owner is asked about "Evening walk", all likely ones
      And no outings are planned

    Scenario: The list of adventures knows it, too
      Given these activities along the trail:
        | id    | name        | sport  | started              | from | to |
        | first | To the mill | hiking | 2026-05-01T08:00:00Z | 0    | 10 |
      And today is 2026-05-03
      When the owner opens the list of adventures
      Then the adventures are:
        | name        | from       | to         | state    | done        |
        | Spring walk | 2026-05-01 | 2026-05-02 | finished |             |
        | Silver Way  | 2026-05-01 | 2026-05-01 | ongoing  | 10 of 40 km |

    Scenario: The owner takes it off
      Given these activities along the trail:
        | id    | name        | sport  | started              | from | to |
        | first | To the mill | hiking | 2026-05-01T08:00:00Z | 0    | 10 |
      And the owner opened the trail
      And the owner says "To the mill" is not part of the trail
      When the owner opens the trail
      Then there are no outings
      And "To the mill" was declined
