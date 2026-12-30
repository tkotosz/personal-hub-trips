Feature: The list of trips

  Rule: The trip that began last comes first, each with its cover

    Scenario: Two trips
      Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
      And the trip "Blue Hills" from 2026-08-10 to 2026-08-12 in "Europe/London"
      And 1 photos on 2026-08-11, one every 5 minutes from 09:00
      And the owner opened the trip
      When the owner opens the list of trips
      Then the trips are "Blue Hills, Silver Coast"
      And "Blue Hills" has a cover
      And "Silver Coast" has no cover

    Scenario: No trips
      When the owner opens the list of trips
      Then there are no trips
