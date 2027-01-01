Feature: The page of a trip

  A page shows each day of a trip with what the hub knows about it: activities, places, weather and photos.

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"

  Rule: An activity belongs to the day it started, by the clocks of the trip

    Scenario: The midnight of the trip decides
      Given these activities:
        | id    | name        | sport   | started              | minutes | km |
        | early | Night walk  | hiking  | 2026-04-30T22:59:00Z | 30      | 2  |
        | one   | First ride  | cycling | 2026-04-30T23:00:00Z | 60      | 20 |
        | two   | Late ride   | cycling | 2026-05-01T22:59:00Z | 120     | 40 |
        | three | Second ride | cycling | 2026-05-01T23:00:00Z | 60      | 21 |
        | after | Home again  | cycling | 2026-05-03T23:00:00Z | 60      | 5  |
      When the owner opens the trip
      Then day 1 has the activities "First ride, Late ride"
      And day 2 has the activities "Second ride"
      And day 3 has no activities

    Scenario: In another time zone the days are others
      Given the owner moves the trip to the time zone "Asia/Tokyo"
      And these activities:
        | id  | name       | sport   | started              | minutes | km |
        | one | First ride | cycling | 2026-05-01T14:59:00Z | 60      | 20 |
        | two | Next ride  | cycling | 2026-05-01T15:00:00Z | 60      | 20 |
      When the owner opens the trip
      Then day 1 has the activities "First ride"
      And day 2 has the activities "Next ride"

    Scenario: The day the clocks change has 23 hours
      Given the trip "Spring" from 2026-03-29 to 2026-03-30 in "Europe/London"
      When the owner opens the trip
      Then day 1 is from "2026-03-29T00:00:00Z" to "2026-03-29T23:00:00Z"

  Rule: A day adds up its activities, and is called as the longest of them until the owner calls it something

    Background:
      Given these activities:
        | id     | name         | sport            | started              | minutes | km   | climb |
        | walk   | To the beach | hiking           | 2026-05-01T07:00:00Z | 30      | 4    |       |
        | ride   | Coast road   | cycling          | 2026-05-01T09:00:00Z | 240     | 60.5 | 700   |
        | dinner | To dinner    | cycling          | 2026-05-01T18:00:00Z | 15      | 2    | 20    |

    Scenario: Several in a day
      When the owner opens the trip
      Then day 1 is called "Coast road" and is a day of cycling
      And day 1 has 66.5 km, 285 minutes and 720 m of climbing
      And the trip has 66.5 km, 285 minutes and 720 m of climbing

    Scenario: The longest is the one that went the farthest, not the one that took the most time
      Given these activities:
        | id   | name           | sport   | started              | minutes | km |
        | last | To the station | cycling | 2026-05-02T09:00:00Z | 30      | 11 |
        | walk | Evening walk   | walking | 2026-05-02T18:00:00Z | 120     | 5  |
      When the owner opens the trip
      Then day 2 is called "To the station" and is a day of cycling

    Scenario: The owner calls it something
      Given the owner calls day 1 "The sea at last"
      When the owner opens the trip
      Then day 1 is called "The sea at last" and is a day of cycling

    Scenario: The weather is that of the longest
      Given "To the beach" had 9 degrees and "Coast road" 17
      When the owner opens the trip
      Then day 1 had 17 degrees

    Scenario: A day without an activity has no title, no numbers and no weather
      When the owner opens the trip
      Then day 2 has no title and no weather
      And day 2 has 0 km, 0 minutes and 0 m of climbing

    Scenario: One is left out, and put back
      Given the owner leaves out "Coast road"
      When the owner opens the trip
      Then day 1 is called "To the beach" and is a day of hiking
      And day 1 has the activities "To the beach, To dinner"
      And day 1 left out "Coast road"
      When the owner puts "Coast road" back
      And the owner opens the trip
      Then day 1 has the activities "To the beach, Coast road, To dinner"
      And day 1 left out nothing

    Scenario: Virtual rides are never part of a trip
      Given these activities:
        | id   | name       | sport        | started              | minutes | km |
        | game | Volcano    | virtual_ride | 2026-05-01T20:00:00Z | 600     | 90 |
      When the owner opens the trip
      Then day 1 has the activities "To the beach, Coast road, To dinner"
      And day 1 left out nothing

  Rule: How far down it went is what was climbed, and how much lower than the start the end was

    Background:
      Given these activities:
        | id    | name            | sport   | started              | minutes | km | climb |
        | ride  | Over the pass   | cycling | 2026-05-01T09:00:00Z | 240     | 60 | 700   |
        | walk  | To dinner       | walking | 2026-05-01T18:00:00Z | 15      | 2  | 20    |
        | roll  | Down the valley | cycling | 2026-05-02T09:00:00Z | 60      | 30 | 0     |
      And these start and end at, in meters:
        | name            | start | end |
        | Over the pass   | 400   | 120 |
        | To dinner       | 120   | 130 |
        | Down the valley | 900   | 200 |

    Scenario: The days and the trip add it up
      When the owner opens the trip
      Then day 1 went 990 m down
      And day 2 went 700 m down
      And nobody knows how far down day 3 went
      And the trip went 1690 m down

    Scenario: The end is higher than the climb says
      Given these activities:
        | id   | name    | sport   | started              | minutes | km | climb |
        | lift | By lift | cycling | 2026-05-03T09:00:00Z | 60      | 5  | 50    |
      And these start and end at, in meters:
        | name    | start | end |
        | By lift | 100   | 600 |
      When the owner opens the trip
      Then day 3 went 0 m down

    Scenario: A part of it would be a wrong number
      Given these activities:
        | id   | name      | sport   | started              | minutes | km | climb |
        | last | Last hill | cycling | 2026-05-01T20:00:00Z | 30      | 8  | 90    |
      When the owner opens the trip
      Then nobody knows how far down day 1 went
      And day 2 went 700 m down
      And nobody knows how far down the trip went

    Scenario: What has no climb takes nothing away
      Given these activities:
        | id    | name      | sport    | started              | minutes | km | climb |
        | swim  | A swim    | swimming | 2026-05-02T17:00:00Z | 30      | 1  | 0     |
        | beach | The beach | walking  | 2026-05-02T18:00:00Z | 30      | 1  |       |
      And these start and end at, in meters:
        | name      | start | end |
        | The beach | 20    | 0   |
      When the owner opens the trip
      Then day 2 went 700 m down
      And the trip went 1690 m down

  Rule: Towns and summits are shown once a day, and those that were new are counted

    Scenario: New places
      Given these activities:
        | id    | name  | sport   | started              | minutes | km | towns               | summits     |
        | one   | Out   | cycling | 2026-05-01T09:00:00Z | 60      | 20 | Northtown, Hilltown*| Blue Hill*  |
        | two   | Back  | cycling | 2026-05-01T12:00:00Z | 60      | 20 | Hilltown, Baytown*  | Blue Hill   |
        | three | On    | cycling | 2026-05-02T12:00:00Z | 60      | 20 | Baytown, Easttown*  |             |
      When the owner opens the trip
      Then day 1 went through "Northtown, Hilltown, Baytown"
      And day 2 went through "Baytown, Easttown"
      And the trip has 3 new towns and 1 new summit

  Rule: Until the owner chooses, the hub suggests up to six photos a day, spread over the day

    Scenario: A few photos are all shown
      Given 4 photos on 2026-05-01, one every 30 minutes from 09:00
      When the owner opens the trip
      Then day 1 shows 4 of 4 photos
      And large pictures are made of them

    Scenario: Many photos
      Given 60 photos on 2026-05-01, one every 5 minutes from 09:00
      When the owner opens the trip
      Then day 1 shows the photos of "09:25, 10:15, 11:05, 11:55, 12:45, 13:35"

    Scenario: What was taken right after another shows the same again
      Given 10 photos on 2026-05-01, one every 1 minutes from 09:00
      When the owner opens the trip
      Then day 1 shows the photos of "09:00, 09:02, 09:04, 09:06, 09:08"

    Scenario: Videos are not suggested
      Given a video on 2026-05-01 at 09:00
      When the owner opens the trip
      Then day 1 shows 0 of 1 photos

    Scenario: Photos that come after the trip
      Given the owner opened the trip
      And 2 photos on 2026-05-02, one every 30 minutes from 09:00
      When the owner opens the trip
      Then day 2 shows 2 of 2 photos

    Scenario: New ones are not suggested once the owner chose
      Given 2 photos on 2026-05-02, one every 30 minutes from 09:00
      And the owner opened the trip
      And the owner chooses the photos of "09:30" for day 2
      And 1 photos on 2026-05-02, one every 30 minutes from 15:00
      When the owner opens the trip
      Then day 2 shows the photos of "09:30"

  Rule: A photo is on the map where it was taken, or where the activity was then

    Scenario: Photos without a position
      Given these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T08:00:00Z | 120     | 40 |
      And "Coast road" went from 10, 20 to 12, 24
      And a photo without a position on 2026-05-01 at 10:00
      And a photo without a position on 2026-05-01 at 13:00
      And a photo on 2026-05-01 at 10:30, taken at 50, 7
      When the owner opens the trip
      Then the photo of "10:00" is on the map at 11, 22
      And the photo of "13:00" is not on the map
      And the photo of "10:30" is on the map at 50, 7

  Rule: A trip of one day also tells where along its way a photo was taken

    Background:
      Given the trip "Up the Hill" from 2026-05-01 to 2026-05-01 in "Europe/London"
      And these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T08:00:00Z | 120     | 40 |
        | walk | Hill walk  | hiking  | 2026-05-01T10:30:00Z | 60      | 6  |
      And "Coast road" went from 10, 20 to 12, 24
      And "Hill walk" went from 12, 24 to 12.1, 24

    Scenario: The activities of the day are one way
      Given a photo without a position on 2026-05-01 at 10:00
      And a photo on 2026-05-01 at 11:40, taken at 12, 24
      When the owner opens the trip
      Then the photo of "10:00" was taken after 20 km
      And the photo of "11:40" was taken after 41 km

    Scenario: The watch was stopped
      Given a photo on 2026-05-01 at 08:50, taken at 10, 20
      And a photo on 2026-05-01 at 11:15, taken at 12, 24
      And a photo on 2026-05-01 at 15:00, taken at 50, 7
      And a photo without a position on 2026-05-01 at 15:30
      When the owner opens the trip
      Then the photo of "08:50" was taken after 0 km
      And the photo of "11:15" was taken after 40 km
      And nobody knows how far along the photo of "15:00" was taken
      And nobody knows how far along the photo of "15:30" was taken

    Scenario: The activity is not part of the trip
      Given a photo on 2026-05-01 at 10:00, taken at 11, 22
      When the owner leaves out "Coast road"
      And the owner opens the trip
      Then nobody knows how far along the photo of "10:00" was taken

    Scenario: The trip gets a second day
      Given a photo without a position on 2026-05-01 at 10:00
      When the owner opens the trip
      Then "Coast road" is shown with more heights
      When the owner lets the trip end on 2026-05-02
      And the owner opens the trip
      Then nobody knows how far along the photo of "10:00" was taken
      And "Coast road" is shown with its heights

  Rule: An activity ended when its recording did

    Background:
      Given these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T09:00:00Z | 120     | 40 |
      And the recording of "Coast road" goes until "2026-05-01T14:30:00Z"

    Scenario: With its breaks
      When the owner opens the trip
      Then "Coast road" ended at "2026-05-01T14:30:00Z"

    Scenario: The recording cannot be read now
      Given recordings cannot be read
      When the owner opens the trip
      Then nobody knows when "Coast road" ended

  Rule: What is gone is left out

    Scenario: A chosen photo that no longer exists
      Given 2 photos on 2026-05-02, one every 30 minutes from 09:00
      And the owner chooses the photos of "09:00, 09:30" for day 2
      And the photo of "09:00" no longer exists
      When the owner opens the trip
      Then day 2 shows the photos of "09:30"

  Rule: The heights are read once

    Background:
      Given these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T09:00:00Z | 120     | 40 |
      And "Coast road" went from 10, 20 to 12, 24

    Scenario: Opened twice
      Given the owner opened the trip
      When the owner opens the trip
      Then "Coast road" is shown with its heights
      And its recording was read once

    Scenario: The recording cannot be read now
      Given recordings cannot be read
      When the owner opens the trip
      Then "Coast road" is shown without its heights
      When recordings can be read again
      And the owner opens the trip
      Then "Coast road" is shown with its heights

  Rule: There is no page of a trip that does not exist

    Scenario: Removed
      Given the owner removes the trip
      When the owner opens the trip
      Then there is no such trip
