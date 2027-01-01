Feature: Playing videos

  A clip is a copy of a video that every browser plays. The service photos makes it, some time after it was asked for.

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And the trip "Silver Coast" from 2026-12-10 to 2026-12-11 in "Europe/London"
    And 2 photos on 2026-12-10, one every 60 minutes from 10:00
    And a video on 2026-12-10 at 12:00

  Rule: A clip is asked for when a video is chosen

    Scenario: A video among the photos
      When the owner chooses the photos of "10:00, 12:00" for day 1
      Then a clip is asked for of the video of "12:00"

    Scenario: Photos alone
      When the owner chooses the photos of "10:00, 11:00" for day 1
      Then no clip is asked for

    Scenario: While none can be made nothing is chosen
      Given no pictures can be made
      When the owner chooses the photos of "12:00" for day 1
      Then it did not work

  Rule: A clip nobody asked for is asked for when the page is renewed for others, once

    Background:
      Given the owner chooses the photos of "10:00, 12:00" for day 1
      And its video was chosen before there were clips

    Scenario: A trip that is shared
      Given the owner shares the trip
      And an hour has passed
      When the shared trips are renewed
      Then a clip is asked for of the video of "12:00"
      Given an hour has passed
      When the shared trips are renewed
      Then a clip is asked for of the video of "12:00"

    Scenario: A trip on the site
      Given the owner opened the trip
      And the owner puts the trip on the site
      When the site is renewed
      Then a clip is asked for of the video of "12:00"

  Rule: Guests play the videos of the page, as long as they are on it

    Background:
      Given the owner chooses the photos of "10:00, 12:00" for day 1
      And the owner shares the trip

    Scenario: Once the clip is made
      Then guests see 2 photos and no video to play
      When the clip of the video of "12:00" is made
      And an hour has passed
      And the shared trips are renewed
      Then guests play the video
      And guests can play nothing else

    Scenario Outline: No longer
      Given the clip of the video of "12:00" is made
      And an hour has passed
      And the shared trips are renewed
      And guests play the video
      When <the owner takes it away>
      Then guests can no longer play the video

      Examples:
        | the owner takes it away                   |
        | the owner stops sharing the trip          |
        | the owner shares the trip without photos  |
        | the owner removes the trip                |

    Scenario: No longer, once the copy followed
      Given the clip of the video of "12:00" is made
      And an hour has passed
      And the shared trips are renewed
      And guests play the video
      When the owner chooses the photos of "10:00" for day 1
      And the shared trips are renewed
      Then guests can no longer play the video

  Rule: Visitors of the owner's site play them too

    Background:
      Given the owner chooses the photos of "10:00, 12:00" for day 1
      And the owner opened the trip
      And the owner puts the trip on the site
      And the site is renewed

    Scenario: Once the clip is made
      Then visitors see 2 photos and no video to play
      When the clip of the video of "12:00" is made
      And an hour has passed
      And the site is renewed
      Then visitors play the video
      And visitors can play nothing else

    Scenario: It stays when the owner changes something else, also while other services are down
      Given the clip of the video of "12:00" is made
      And an hour has passed
      And the site is renewed
      And visitors play the video
      When the other services are out of reach
      And the owner writes "Two days of sun." about the trip
      Then visitors play the video

    Scenario Outline: No longer, at once, also while other services are down
      Given the clip of the video of "12:00" is made
      And an hour has passed
      And the site is renewed
      And visitors play the video
      When the other services are out of reach
      And <the owner takes it away>
      Then visitors can no longer play the video

      Examples:
        | the owner takes it away                              |
        | the owner chooses the photos of "10:00" for day 1    |
        | the owner takes the trip off the site                |
        | the owner removes the trip                           |
