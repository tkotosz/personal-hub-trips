Feature: Sharing a trip

  Background:
    Given these activities:
      | id   | name       | sport   | started              | minutes | km |
      | ride | Coast road | cycling | 2026-05-01T09:00:00Z | 120     | 40 |
    And the trip "Silver Coast" from 2026-05-01 to 2026-05-02 in "Europe/London"
    And 2 photos on 2026-05-01, one every 60 minutes from 10:00
    And the owner writes "Two days of sun." about the trip
    And the owner notes "Wind all day." on day 1
    And the owner opened the trip
    And the owner writes "Low tide" under the photo of "10:00"
    And the owner opened the trip

  Rule: Only the owner sees a trip until they share it, and again when they stop

    Scenario: Shared, and no longer
      When the owner shares the trip
      Then guests see the trip "Silver Coast" with "Coast road"
      And the list says that it is shared
      When the owner stops sharing the trip
      Then guests see nothing
      And the list says that it is not shared

    Scenario: Shared again it has another address
      Given the owner shares the trip
      When the owner stops sharing the trip
      And the owner shares the trip
      Then the address is another one
      And guests see nothing at the address of before

    Scenario: A trip that is removed
      Given the owner shares the trip
      When the owner removes the trip
      Then guests see nothing

    Scenario: A trip that does not exist
      Given the owner removes the trip
      When the owner shares the trip
      Then there is no such trip
      When the owner stops sharing the trip
      Then there is no such trip

  Rule: The owner decides what guests see, and the address stays

    Scenario: Everything
      When the owner shares the trip
      Then guests read "Two days of sun." and "Wind all day."
      And guests see 2 photos, one of them "Low tide"

    Scenario: Without the notes
      Given the owner shares the trip
      When the owner shares the trip without notes
      Then the address is the same
      And guests read no notes
      And guests see 2 photos, one of them "Low tide"

    Scenario: Without the photos
      When the owner shares the trip without photos
      Then guests read "Two days of sun." and "Wind all day."
      And guests see no photos

    Scenario: The main photo of a day
      Given the owner makes the photo of "11:00" the main one of day 1
      When the owner shares the trip
      Then guests see the photo of "11:00" as the main one of the day
      When the owner shares the trip without photos
      Then guests see no main photo of the day

  Rule: Guests see a photo large when it is on the page, and no other file

    Scenario: A photo of the page, one that was taken off, and any other
      Given the photo of "10:00" has a large picture
      When the owner shares the trip
      Then guests see the photo of "10:00" small
      And guests see the photo of "10:00" large
      And guests cannot have another picture
      When the owner chooses the photos of "11:00" for day 1
      And the shared trips are renewed
      Then guests can no longer have that photo

  Rule: What guests see follows the trip

    Scenario: After a change of the owner's
      Given the owner shares the trip
      When the owner calls the trip "Golden Coast"
      Then guests see the trip "Silver Coast" with "Coast road"
      When the shared trips are renewed
      Then guests see the trip "Golden Coast" with "Coast road"
      And no shared trip has to be renewed

    Scenario: After another main photo was chosen
      Given the owner shares the trip
      Then guests see no main photo of the day
      When the owner makes the photo of "11:00" the main one of day 1
      And the shared trips are renewed
      Then guests see the photo of "11:00" as the main one of the day

    Scenario: After an hour, for what changed elsewhere
      Given the owner shares the trip
      And "Coast road" is now called "Cliff road"
      Then no shared trip has to be renewed
      When an hour has passed
      And the shared trips are renewed
      Then guests see the trip "Silver Coast" with "Cliff road"
