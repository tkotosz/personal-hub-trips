Feature: The picture that stands beside a link to a page of the owner's site

  Made of the page's cover, after the copy visitors get, which never waits for it.

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And these activities:
      | id   | name       | sport   | started              | minutes | km |
      | ride | Coast road | cycling | 2026-12-10T09:00:00Z | 120     | 40 |
    And the trip "Silver Coast" from 2026-12-10 to 2026-12-10 in "Europe/London"
    And 2 photos on 2026-12-10, one every 60 minutes from 10:00
    And the owner opened the trip
    And the photo of "10:00" has the large picture "lighthouse"
    And the photo of "11:00" has the large picture "harbor"
    And the owner makes the photo of "10:00" the cover

  Scenario: It is made after the trip was put on the site
    When the owner puts the trip on the site
    Then visitors find "silver-coast-2026"
    And a link to the trip has no picture
    When the next preview is made
    Then a link to the trip has the picture "lighthouse"
    And no preview has to be made

  Scenario: Another cover
    Given the owner puts the trip on the site
    And the next preview is made
    When the owner makes the photo of "11:00" the cover
    Then a link to the trip has no picture
    When the next preview is made
    Then a link to the trip has the picture "harbor"

  Scenario: The cover has no large picture yet
    Given the photo of "10:00" has no large picture
    When the owner puts the trip on the site
    Then no preview has to be made
    Given the photo of "10:00" has the large picture "lighthouse"
    When an hour has passed
    And the site is renewed
    And the next preview is made
    Then a link to the trip has the picture "lighthouse"

  Scenario Outline: It can't be made, and is tried again later
    Given the large picture "lighthouse" <is>
    And the owner puts the trip on the site
    When the next preview is made
    Then visitors find "silver-coast-2026"
    And a link to the trip has no picture
    And no preview has to be made
    Given the large picture "lighthouse" is there
    When 10 minutes have passed
    And the next preview is made
    Then a link to the trip has the picture "lighthouse"

    Examples:
      | is              |
      | is not there    |
      | cannot be read  |
      | is out of reach |

  Scenario: What the owner takes away is gone at once
    Given the owner puts the trip on the site
    And the next preview is made
    And the other services are out of reach
    When the owner chooses the photos of "11:00" for day 1
    Then a link to the trip has no picture
    And visitors can't have the preview there was

  Scenario: Taken off the site, and put on again
    Given the owner puts the trip on the site
    And the next preview is made
    When the owner takes the trip off the site
    Then visitors can't have the preview there was
    When the owner puts the trip on the site
    And the next preview is made
    Then a link to the trip has the picture "lighthouse"
    And visitors can't have the preview there was
