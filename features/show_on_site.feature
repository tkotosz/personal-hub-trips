Feature: A trip on the owner's site

  Anyone can read the site. It has only what the owner put there, and says of a day only once it has been over for a
  day.

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And these activities:
      | id   | name       | sport        | started              | minutes | km |
      | ride | Coast road | cycling      | 2026-12-10T09:00:00Z | 120     | 40 |
      | walk | Dune walk  | hiking       | 2026-12-10T15:00:00Z | 60      | 5  |
      | game | Game       | virtual_ride | 2026-12-10T19:00:00Z | 60      | 20 |
      | home | Way home   | cycling      | 2026-12-11T09:00:00Z | 60      | 15 |
    And "Way home" went from 10, 20 to 10.1, 20.1
    And the trip "Silver Coast" from 2026-12-10 to 2026-12-11 in "Europe/London"
    And 2 photos on 2026-12-10, one every 60 minutes from 10:00
    And a photo without a position on 2026-12-11 at 09:30
    And the owner writes "Two days of sun." about the trip
    And the owner notes "Wind all day." on day 1
    And the owner opened the trip

  Rule: Only what the owner puts on the site is there

    Scenario: A trip is put on the site
      Then visitors find nothing
      When the owner puts the trip on the site
      Then visitors find "silver-coast-2026"
      And visitors see the days "1 Coast road, 2 Way home" and 60 km
      And for visitors the trip is over since 2026-12-11
      And visitors read "Two days of sun." and "Wind all day."
      And the list of adventures says that it is on the site

    Scenario: Nobody made a trip
      Given the owner says that "" made the trail, with the website "none"
      When the owner puts the trip on the site
      Then visitors find "silver-coast-2026"
      And visitors read of nobody who made the trip

    Scenario: What the hub suggested and the owner saw is their choice from then on
      When the owner puts the trip on the site
      Then visitors see 2 photos of day 1
      And visitors see 1 photo of day 2
      Given 3 photos on 2026-12-11, one every 5 minutes from 12:00
      And the owner opened the trip
      When the site is renewed
      Then visitors see 1 photo of day 2

    Scenario: Photos that came after the owner opened the trip
      Given 12 photos on 2026-12-10, one every 5 minutes from 12:00
      When the owner puts the trip on the site
      Then visitors see the photos of "10:00, 11:00" on day 1
      Given 12 photos on 2026-12-11, one every 5 minutes from 12:00
      When the owner puts the trip on the site as "by-the-sea"
      Then visitors see 1 photo of day 2

    Scenario: The first photos of a day came after the owner opened the trip
      Given the trip "Golden Coast" from 2026-12-09 to 2026-12-10 in "Europe/London"
      And the owner opened the trip
      And 2 photos on 2026-12-09, one every 60 minutes from 10:00
      When the owner puts the trip on the site
      Then visitors see no photos of day 1
      And visitors see 2 photos of day 2
      Given the owner opened the trip
      When the owner puts the trip on the site
      Then visitors see 2 photos of day 1

    Scenario: The hub suggests others while the owner has the page open
      Given 12 photos on 2026-12-10, one every 5 minutes from 10:30
      And 2 photos on 2026-12-11, one every 5 minutes from 08:00
      And the trip is put together anew, without the owner looking
      When the owner puts the trip on the site
      Then visitors see the photos of "11:00" on day 1
      And visitors see the photos of "09:30" on day 2

    Scenario: The hub suggests only others while the owner has the page open
      Given 10 photos on 2026-12-10, one every 5 minutes from 10:05
      And 10 photos on 2026-12-10, one every 5 minutes from 11:05
      And the trip is put together anew, without the owner looking
      When the owner puts the trip on the site
      Then visitors see no photos of day 1
      And the photos of day 1 are still the hub's suggestion
      And visitors see 1 photo of day 2

    Scenario: The app does not say which photos the page shows
      Given the owner chooses the photos of "10:00" for day 1
      And the app does not say which photos the page shows
      When the owner puts the trip on the site
      Then visitors see the photos of "10:00" on day 1
      And visitors see no photos of day 2
      And the photos of day 2 are still the hub's suggestion

    Scenario: The main photo of a day whose photos are still the hub's suggestion
      Given the owner makes the photo of "11:00" the main one of day 1
      And the app does not say which photos the page shows
      When the owner puts the trip on the site
      Then visitors see no photo of day 1 as its main one
      When the owner chooses the photos of "10:00, 11:00" for day 1
      And the site is renewed
      Then visitors see photo 2 of day 1 as its main one
      And visitors see no photo of day 2 as its main one

    Scenario: Nothing is chosen when it could not be put on the site
      Given the other services are out of reach
      When the owner puts the trip on the site
      Then it did not work
      When the other services answer again
      Then visitors find nothing
      And the photos of day 1 are still the hub's suggestion
      And the photos of day 2 are still the hub's suggestion

    Scenario: What the owner chose stays as it is
      Given the owner opened the trip
      And the owner chooses the photos of "10:00" for day 1
      And the owner chooses no photos for day 2
      When the owner puts the trip on the site
      Then visitors see the photos of "10:00" on day 1
      And visitors see no photos of day 2

    Scenario: What was suggested for a day the trip no longer has
      Given the owner lets the trip end on 2026-12-10
      When the owner puts the trip on the site
      And the owner lets the trip end on 2026-12-11
      And the site is renewed
      Then visitors see 2 photos of day 1
      And visitors see no photos of day 2

    Scenario: Without the notes
      When the owner puts the trip on the site without notes
      Then visitors find "silver-coast-2026"
      And visitors read no notes
      When the owner puts the trip on the site
      Then visitors read "Two days of sun." and "Wind all day."

    Scenario: A trip that is not there
      When the owner removes the trip
      And the owner puts the trip on the site
      Then there is no such trip, trail or lake
      When the owner takes the trip off the site
      Then there is no such trip, trail or lake

  Rule: A day is on the site once it has been over for 24 hours, by the clocks there

    Scenario: A trip under way
      Given it is "2026-12-11T23:59:59Z"
      When the owner puts the trip on the site
      Then it is refused: "id" is NOTHING_TO_SHOW
      And visitors find nothing
      Given it is "2026-12-12T00:00:00Z"
      When the owner puts the trip on the site
      Then visitors see the days "1 Coast road" and 45 km
      And for visitors the trip goes on
      Given it is "2026-12-13T00:00:00Z"
      When the site is renewed
      Then visitors see the days "1 Coast road, 2 Way home" and 60 km
      And for visitors the trip is over since 2026-12-11

    Scenario: A day that comes later has no photos until the owner chooses them
      Given it is "2026-12-12T00:00:00Z"
      And the owner chooses the photos of "10:00" for day 1
      And the owner puts the trip on the site
      And a photo on 2026-12-12 at 10:00, taken at 10, 20
      And the owner lets the trip end on 2026-12-12
      And it is "2026-12-14T00:00:00Z"
      When the site is renewed
      Then visitors see the days "1 Coast road, 2 Way home, 3 " and 60 km
      And visitors see no photos of day 3
      When the owner chooses all photos of day 3
      And the site is renewed
      Then visitors see 1 photo of day 3

    Scenario: An activity that goes on past midnight
      Given these activities:
        | id    | name       | sport  | started              | minutes | km |
        | night | Night walk | hiking | 2026-12-11T20:00:00Z | 900     | 30 |
      And it is "2026-12-13T10:59:59Z"
      When the owner puts the trip on the site
      Then visitors see the days "1 Coast road" and 45 km
      And for visitors the trip goes on
      Given it is "2026-12-13T11:00:00Z"
      When the site is renewed
      Then visitors see the days "1 Coast road, 2 Night walk" and 90 km
      And for visitors the trip is over since 2026-12-11

    Scenario: An activity with a pause ends when its recording ends
      Given "Way home" was recorded until "2026-12-12T18:00:00Z"
      And it is "2026-12-13T17:59:59Z"
      When the owner puts the trip on the site
      Then visitors see the days "1 Coast road" and 45 km
      Given it is "2026-12-13T18:00:00Z"
      When the site is renewed
      Then visitors see the days "1 Coast road, 2 Way home" and 60 km

    Scenario: While a recording cannot be read, nobody knows when its activity ended
      Given these activities:
        | id    | name       | sport   | started              | minutes | km |
        | night | Night ride | cycling | 2026-12-11T20:00:00Z | 360     | 60 |
      And the recording of "Night ride" goes until "2026-12-12T11:00:00Z"
      And recordings cannot be read
      And it is "2026-12-13T08:00:00Z"
      When the owner puts the trip on the site
      Then visitors see the days "1 Coast road" and 45 km
      And for visitors the trip goes on
      When recordings can be read again
      And it is "2026-12-13T09:30:00Z"
      And the site is renewed
      Then visitors see the days "1 Coast road" and 45 km
      Given it is "2026-12-13T11:00:00Z"
      When the site is renewed
      Then visitors see the days "1 Coast road, 2 Night ride" and 120 km

    Scenario: No day to show while a recording cannot be read
      Given these activities:
        | id    | name       | sport   | started              | minutes | km |
        | early | Early ride | cycling | 2026-12-10T06:00:00Z | 60      | 20 |
      And the recording of "Early ride" goes until "2026-12-10T07:00:00Z"
      And recordings cannot be read
      When the owner puts the trip on the site
      Then it is refused: "id" is NOTHING_TO_SHOW
      And visitors find nothing
      And the photos of day 1 are still the hub's suggestion
      And the photos of day 2 are still the hub's suggestion

    Scenario: One on the site stays on it while there is nothing to show
      Given the owner puts the trip on the site
      And these activities:
        | id    | name       | sport   | started              | minutes | km |
        | early | Early ride | cycling | 2026-12-10T06:00:00Z | 60      | 20 |
      And the recording of "Early ride" goes until "2026-12-10T07:00:00Z"
      And recordings cannot be read
      When an hour has passed
      And the site is renewed
      Then visitors find nothing
      When the owner puts the trip on the site without notes
      And recordings can be read again
      And the site is renewed
      Then visitors see the days "1 Coast road, 2 Way home" and 80 km
      And visitors read no notes

    Scenario: Nothing of the days after one that is held back
      Given "Coast road" was recorded until "2026-12-12T18:00:00Z"
      And it is "2026-12-13T12:00:00Z"
      When the owner puts the trip on the site
      Then it is refused: "id" is NOTHING_TO_SHOW
      And visitors find nothing
      When the owner leaves out "Coast road"
      And the owner puts the trip on the site
      Then visitors see the days "1 Dune walk, 2 Way home" and 20 km

  Rule: Only a trip of one day tells the times of a clock

    Background:
      Given "Coast road" was recorded until "2026-12-10T14:30:20Z"
      And the trip "Up the Hill" from 2026-12-10 to 2026-12-10 in "Europe/London"
      And the owner opened the trip

    Scenario: Once its day has been over for 24 hours
      Given it is "2026-12-11T23:59:59Z"
      When the owner puts the trip on the site
      Then it is refused: "id" is NOTHING_TO_SHOW
      And visitors find nothing
      Given it is "2026-12-12T00:00:00Z"
      When the owner puts the trip on the site
      Then for visitors the trip is over since 2026-12-10
      And visitors read that "Coast road" went from "2026-12-10T09:00Z" to "2026-12-10T14:30Z"
      And visitors read that the photos were taken at "2026-12-10T10:00Z, 2026-12-10T11:00Z"

    Scenario: It gets a second day while other services are down
      Given the owner puts the trip on the site
      And the other services are out of reach
      When the owner lets the trip end on 2026-12-11
      Then visitors see 2 photos of day 1
      And visitors read no times

    Scenario: One of two days is over
      Given the owner lets the trip end on 2026-12-11
      And it is "2026-12-12T00:00:00Z"
      When the owner puts the trip on the site
      Then for visitors the trip goes on
      And visitors see 2 photos of day 1
      And visitors read no times

  Rule: What the owner takes away is gone at once, also while other services are down

    Background:
      Given the owner puts the trip on the site
      And the owner opened the trip
      And the owner writes "Low tide" under the photo of "10:00"
      And the site is renewed
      And the other services are out of reach

    Scenario: A photo
      When the owner chooses the photos of "10:00" for day 1
      Then visitors see 1 photo of day 1
      And visitors can have 2 pictures of the 3 there were

    Scenario: The main photo of a day
      When the owner makes the photo of "11:00" the main one of day 1
      Then visitors see photo 2 of day 1 as its main one
      When the owner takes back the main photo of day 1
      Then visitors see no photo of day 1 as its main one
      When the owner makes the photo of "11:00" the main one of day 1
      And the owner chooses the photos of "10:00" for day 1
      Then visitors see no photo of day 1 as its main one

    Scenario: All photos of a day
      When the owner chooses no photos for day 1
      Then visitors see no photos of day 1
      And visitors can have 1 picture of the 3 there were

    Scenario: What stands under a photo
      Then visitors read "Low tide" under a photo of day 1
      When the owner writes "" under the photo of "10:00"
      Then visitors read nothing under the photos of day 1

    Scenario: What the owner wrote
      When the owner writes "" about the trip
      And the owner notes "" on day 1
      Then visitors read no notes

    Scenario: All that the owner wrote
      When the owner puts the trip on the site without notes
      Then the owner reads that the rest follows
      And visitors read no notes
      And visitors see the days "1 Coast road, 2 Way home" and 60 km
      And visitors can have 3 pictures of the 3 there were
      When the other services answer again
      And the site is renewed
      Then visitors read no notes
      When the owner puts the trip on the site without notes
      Then the owner reads that all of it is on the site

    Scenario: Its address
      When the owner puts the trip on the site as "by-the-sea"
      Then the owner reads that the rest follows
      And visitors find "by-the-sea"
      And visitors read "Two days of sun." and "Wind all day."

    Scenario: Another trip is not put on while they are down
      Given the trip "Golden Coast" from 2026-12-10 to 2026-12-10 in "Europe/London"
      When the owner puts the trip on the site
      Then it did not work
      And visitors find "silver-coast-2026"

    Scenario: An activity
      When the owner leaves out "Coast road"
      Then visitors see the days "1 Dune walk, 2 Way home" and 20 km

    Scenario: The way of an activity, also where its photos were
      Then visitors see a photo of day 2 at 10.05, 20.05
      When the owner leaves out "Way home"
      Then visitors see 1 photo of day 2
      And visitors see no place of the photos of day 2
      And visitors see a photo of day 1 at 10, 20

    Scenario: A day
      When the owner lets the trip end on 2026-12-10
      Then visitors see the days "1 Coast road" and 45 km
      And visitors can have 2 pictures of the 3 there were

    Scenario: All of it
      When the owner takes the trip off the site
      Then visitors find nothing
      And visitors can have 0 pictures of the 3 there were
      And the address "silver-coast-2026" leads nowhere

    Scenario: The trip itself
      When the owner removes the trip
      Then visitors find nothing
      And visitors can have 0 pictures of the 3 there were

  Rule: What visitors see follows the trip

    Scenario: What was added, after a while
      Given the owner puts the trip on the site
      And the site is renewed
      Then nothing on the site has to be renewed
      When the owner notes "The sea was warm." on day 2
      And "Coast road" is now called "Cliff road"
      And the site is renewed
      Then visitors see the days "1 Cliff road, 2 Way home" and 60 km
      And nothing on the site has to be renewed

    Scenario: What changed elsewhere, after an hour
      Given the owner puts the trip on the site
      And the site is renewed
      And "Coast road" is now called "Cliff road"
      Then nothing on the site has to be renewed
      When an hour has passed
      And the site is renewed
      Then visitors see the days "1 Cliff road, 2 Way home" and 60 km

    Scenario: The large picture of a photo is there once it is made
      Given the owner puts the trip on the site
      And the site is renewed
      And the owner opened the trip
      Then visitors cannot have the photo of "10:00" large
      Given the photo of "10:00" has a large picture
      Then nothing on the site has to be renewed
      When 3 minutes have passed
      And the site is renewed
      Then visitors can have the photo of "10:00" large

  Rule: Pictures have other names each time the trip is put on the site

    Scenario: Taken off and put on again
      Given the owner puts the trip on the site
      When the owner takes the trip off the site
      And the owner puts the trip on the site
      Then visitors see 2 photos of day 1
      And visitors can have 0 pictures of the 3 there were

    Scenario: Shown in another way
      Given the owner puts the trip on the site
      When the owner puts the trip on the site without notes
      Then visitors can have 3 pictures of the 3 there were

  Rule: An address is never another's

    Scenario: Another address
      Given the owner puts the trip on the site
      When the owner puts the trip on the site as "by-the-sea"
      Then visitors find "by-the-sea"
      And the address "silver-coast-2026" leads to "by-the-sea"
      When the owner puts the trip on the site
      Then visitors find "by-the-sea"

    Scenario: It keeps its address while it is off the site
      Given the owner puts the trip on the site as "by-the-sea"
      When the owner takes the trip off the site
      Then its address would be "by-the-sea"

    Scenario: Another trip of that name
      Given the owner puts the trip on the site
      And the trip "Silver Coast" from 2026-12-10 to 2026-12-10 in "Europe/London"
      Then its address would be "silver-coast-2026-2"
      When the owner puts the trip on the site as "silver-coast-2026"
      Then it is refused: "slug" is SLUG_TAKEN
      And visitors find "silver-coast-2026"
      When the owner puts the trip on the site
      Then visitors find "silver-coast-2026, silver-coast-2026-2"

    Scenario Outline: What is no address
      When the owner puts the trip on the site as "<slug>"
      Then it is refused: "slug" is INVALID_SLUG
      And visitors find nothing

      Examples:
        | slug          |
        | Silver-Coast  |
        | silver coast  |
        | silver--coast |
        | -silver       |
