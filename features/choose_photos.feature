Feature: Choosing photos

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
    And 5 photos on 2026-05-01, one every 30 minutes from 09:00

  Rule: The owner's choice is what a day shows, in the order the photos were taken

    Scenario: Some of them
      When the owner chooses the photos of "10:30, 09:30" for day 1
      And the owner opens the trip
      Then day 1 shows the photos of "09:30, 10:30"
      And large pictures are made of them

    Scenario: None
      When the owner chooses no photos for day 1
      And the owner opens the trip
      Then day 1 shows 0 of 5 photos

    Scenario: One of another day
      When the owner chooses the photos of "09:30" for day 2
      Then it is refused: "photoIds" is NOT_OF_DAY

    Scenario: One that does not exist
      When the owner chooses a photo that does not exist for day 1
      Then it is refused: "photoIds" is NOT_OF_DAY

    Scenario: Many of one day
      Given 120 photos on 2026-05-02, one every 5 minutes from 09:00
      When the owner chooses all photos of day 2
      And the owner opens the trip
      Then day 2 shows 120 of 120 photos

    Scenario: More than a day can show
      Given 210 photos on 2026-05-02, one every 4 minutes from 09:00
      When the owner chooses all photos of day 2
      Then it is refused: "photoIds" is TOO_MANY

    Scenario: While no large pictures can be made nothing is chosen
      Given the owner chooses the photos of "09:30" for day 1
      And no pictures can be made
      When the owner chooses the photos of "10:30" for day 1
      Then it did not work
      When the owner opens the trip
      Then day 1 shows the photos of "09:30"

  Rule: The cover is a photo of the page, one from the middle until the owner chooses

    Background:
      Given the owner opened the trip

    Scenario: Until then
      When the owner opens the trip
      Then the cover is the photo of "10:00"

    Scenario: Chosen
      When the owner makes the photo of "09:30" the cover
      And the owner opens the trip
      Then the cover is the photo of "09:30"

    Scenario: No longer on the page
      Given the owner makes the photo of "09:30" the cover
      When the owner chooses the photos of "11:00" for day 1
      And the owner opens the trip
      Then the cover is the photo of "11:00"

    Scenario: One that is not on the page
      Given the owner chooses the photos of "11:00" for day 1
      When the owner makes the photo of "09:30" the cover
      Then it is refused: "coverPhotoId" is NOT_SHOWN

  Rule: The main photo of a day is a choice of its own, apart from the cover

    Background:
      Given the owner opened the trip

    Scenario: The cover is not the main photo of its day
      When the owner makes the photo of "09:30" the cover
      And the owner opens the trip
      Then day 1 has no main photo

    Scenario: Chosen, from the photos the hub suggested
      When the owner makes the photo of "09:30" the main one of day 1
      And the owner opens the trip
      Then the main photo of day 1 is the one of "09:30"
      And the cover is the photo of "10:00"
      And the photos of day 1 are still the hub's suggestion

    Scenario: One photo may be both
      When the owner makes the photo of "09:30" the main one of day 1
      And the owner makes the photo of "09:30" the cover
      And the owner opens the trip
      Then the main photo of day 1 is the one of "09:30"
      And the cover is the photo of "09:30"

    Scenario: Taken back
      Given the owner makes the photo of "09:30" the main one of day 1
      When the owner takes back the main photo of day 1
      And the owner opens the trip
      Then day 1 has no main photo

    Scenario: Taken off the page, and put back
      Given the owner makes the photo of "09:30" the main one of day 1
      When the owner chooses the photos of "10:00, 11:00" for day 1
      And the owner opens the trip
      Then day 1 has no main photo
      When the owner chooses the photos of "09:30, 11:00" for day 1
      And the owner opens the trip
      Then the main photo of day 1 is the one of "09:30"

    Scenario: It no longer exists
      Given the owner chooses the photos of "09:30, 11:00" for day 1
      And the owner makes the photo of "09:30" the main one of day 1
      And the photo of "09:30" no longer exists
      When the owner opens the trip
      Then day 1 has no main photo

    Scenario: One that is not on the page
      Given the owner chooses the photos of "11:00" for day 1
      When the owner makes the photo of "09:30" the main one of day 1
      Then it is refused: "photoId" is NOT_OF_DAY

    Scenario: One of another day
      When the owner makes the photo of "09:30" the main one of day 2
      Then it is refused: "photoId" is NOT_OF_DAY

  Rule: A caption stands under a photo of the page

    Background:
      Given the owner opened the trip

    Scenario: Written and taken away
      When the owner writes "Low tide" under the photo of "09:30"
      And the owner opens the trip
      Then under the photo of "09:30" stands "Low tide"
      When the owner writes "" under the photo of "09:30"
      And the owner opens the trip
      Then under the photo of "09:30" stands nothing

    Scenario: A photo that is not on the page
      Given the owner chooses the photos of "11:00" for day 1
      When the owner writes "Low tide" under the photo of "09:30"
      Then it is refused: "photoId" is NOT_SHOWN
