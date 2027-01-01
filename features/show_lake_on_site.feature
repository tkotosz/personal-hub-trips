Feature: The laps around a lake on the owner's site

  A lake with a page of its own can be put on the site: Around Mirror Lake. Anyone can read it there, so it says only what
  was over for a day, and nothing of a ride the owner keeps off the site.

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And the lake "Mirror Lake", 11 km around
    And these rides were recorded:
      | name       | started              | ended                | km |
      | Spring lap | 2026-05-01T07:00:00Z | 2026-05-01T07:40:00Z | 12 |
      | Fog lap    | 2026-10-03T07:00:00Z | 2026-10-03T07:35:00Z | 13 |
    And "Spring lap" was a lap around "Mirror Lake"
    And "Fog lap" was a lap around "Mirror Lake"

  Rule: Only what the owner puts on the site is there

    Scenario: A lake is put on the site
      Then the address "around-mirror-lake" leads nowhere
      When the owner puts "Mirror Lake" on the site
      Then visitors find the lakes "around-mirror-lake"
      And visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And the address "around-mirror-lake" leads to a lake
      And visitors find nothing among the adventures
      And visitors see no list of lakes

    Scenario: Its line is there whatever the app says about notes
      When the owner puts "Mirror Lake" on the site without notes
      Then visitors read "Once around the water" about it

    Scenario: A lake without a page of its own
      Given "Mirror Lake" has no page of its own
      When the owner puts "Mirror Lake" on the site
      Then it is refused: "id" is NO_PAGE
      And visitors find no lakes

    Scenario: A lake nobody rode around
      Given the lake "Lantern Lake", 40 km around
      When the owner puts "Lantern Lake" on the site
      Then it is refused: "id" is NOTHING_TO_SHOW
      And visitors find no lakes

    Scenario: Another lake of that name
      Given the owner puts "Mirror Lake" on the site
      And the lake "Mirror  lake", 40 km around
      And "Fog lap" was a lap around "Mirror  lake"
      When the owner puts "Mirror  lake" on the site
      Then visitors find the lakes "around-mirror-lake, around-mirror-lake-2"

    Scenario: Nothing changes when it could not be put on the site
      Given the other services are out of reach
      When the owner puts "Mirror Lake" on the site
      Then it did not work
      And visitors find no lakes

  Rule: A lap is on the site once its rides and their days have been over for 24 hours

    Scenario: A lap of yesterday
      Given these rides were recorded:
        | name      | started              | ended                | km |
        | Quick lap | 2026-12-15T07:00:00Z | 2026-12-15T07:30:00Z | 12 |
      And "Quick lap" was a lap around "Mirror Lake"
      And it is "2026-12-16T23:59:59Z"
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And visitors read nothing of "Quick lap", "2026-12-15" or "1800"
      Given it is "2026-12-17T00:00:00Z"
      When the site is renewed
      Then visitors see the laps "Spring lap, Fog lap, Quick lap*" around it, 37 km in all

    Scenario: A lap that went on past midnight
      Given these rides were recorded:
        | name      | started              | ended                | km |
        | Night lap | 2026-12-14T21:00:00Z | 2026-12-15T10:00:00Z | 12 |
      And "Night lap" was a lap around "Mirror Lake"
      And it is "2026-12-16T09:59:59Z"
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      Given it is "2026-12-16T10:00:00Z"
      When the site is renewed
      Then visitors see the laps "Spring lap, Fog lap*, Night lap" around it, 37 km in all

    Scenario: A lap of several days is there as a whole or not at all
      Given these rides were recorded:
        | name     | started              | ended                | km |
        | West bay | 2026-12-13T07:00:00Z | 2026-12-13T07:20:00Z | 6  |
        | East bay | 2026-12-14T07:00:00Z | 2026-12-14T07:20:00Z | 6  |
      And "West bay" and "East bay" were one lap around "Mirror Lake"
      And it is "2026-12-15T23:59:59Z"
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And visitors read nothing of "West bay", "2026-12-13" or "2026-12-14"
      Given it is "2026-12-16T00:00:00Z"
      When the site is renewed
      Then visitors see the laps "Spring lap, Fog lap*, West bay" around it, 37 km in all

    Scenario: While nobody knows when a ride ended
      Given these rides were recorded:
        | name      | started              | ended | km |
        | Quick lap | 2026-12-10T07:00:00Z |       | 12 |
      And "Quick lap" was a lap around "Mirror Lake"
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all

    Scenario: The only lap was yesterday
      Given the lake "Lantern Lake", 40 km around
      And these rides were recorded:
        | name     | started              | ended                | km |
        | Long lap | 2026-12-15T07:00:00Z | 2026-12-15T09:00:00Z | 41 |
      And "Long lap" was a lap around "Lantern Lake"
      When the owner puts "Lantern Lake" on the site
      Then it is refused: "id" is NOTHING_TO_SHOW

  Rule: A lap with a ride that is kept off the site is nowhere on it

    Scenario: The fastest one
      Given "Fog lap" is kept off the site
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      And visitors read nothing of "Fog lap", "2026-10-03" or "2100"

    Scenario: One ride of several
      Given these rides were recorded:
        | name     | started              | ended                | km |
        | West bay | 2026-07-01T07:00:00Z | 2026-07-01T07:20:00Z | 6  |
        | East bay | 2026-07-02T07:00:00Z | 2026-07-02T07:20:00Z | 6  |
      And "West bay" and "East bay" were one lap around "Mirror Lake"
      And "East bay" is kept off the site
      When the owner puts "Mirror Lake" on the site
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And visitors read nothing of "West bay", "2026-07-01" or "2026-07-02"

    Scenario: Kept off the site later
      Given 2 photos were taken on "Fog lap", and the owner chose 2
      And the owner puts "Mirror Lake" on the site
      And the site is renewed
      And "Fog lap" is kept off the site
      When an hour has passed
      And the site is renewed
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      And visitors can have none of the pictures there were

    Scenario: Kept off the site later, while the photos are out of reach
      Given 2 photos were taken on "Fog lap", and the owner chose 2
      And 1 photos were taken on "Spring lap", and the owner chose 1
      And the owner puts "Mirror Lake" on the site
      And the site is renewed
      And "Fog lap" is kept off the site
      And the photos are out of reach
      When an hour has passed
      And the site can't be renewed
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      And visitors see 1 photo of "Spring lap"
      And visitors can have 1 of the 3 pictures there were
      When the owner says "Not a lap" of "Spring lap"
      And the owner says "It was a lap" of "Spring lap"
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      When "Fog lap" is no longer kept off the site
      And the photos can be reached again
      And the site is renewed
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And visitors can have 3 of the 3 pictures there were

    Scenario: The only ones
      Given "Fog lap" is kept off the site
      And "Spring lap" is kept off the site
      When the owner puts "Mirror Lake" on the site
      Then it is refused: "id" is NOTHING_TO_SHOW

  Rule: Of a longer ride only the part around the lake is on the site

    The rest of it says where the owner set out from.

    Background:
      Given these rides:
        | id  | name      | started              | minutes | km | goes                                  |
        | far | From home | 2026-07-01T07:00:00Z | 150     | 43 | around the lake, from a door far away |
      And the lake file "mirror.gpx"
      And the file of another lake "elsewhere.gpx"
      And "Spring lap" is not the fastest, because "The gate was closed"
      And "Fog lap" is not the fastest, because "Nobody saw the way"

    Scenario: A lap the owner said something about, and another outline
      Given the owner opens the lake "Mirror Lake"
      And "From home" is not the fastest, because "A gap"
      When the owner puts "Mirror Lake" on the site
      Then visitors see "From home" only near the lake
      When the owner draws "Mirror Lake" from "elsewhere.gpx"
      Then visitors see the laps "Spring lap, Fog lap" around it, 25 km in all
      And visitors read nothing of "From home", "2026-07-01" or "A gap"
      When the owner opens the lake "Mirror Lake"
      Then the owner sees that "From home" is not on the site
      When the owner draws "Mirror Lake" from "mirror.gpx"
      Then visitors see "From home" only near the lake

    Scenario: A lap that was added by hand, and another length of the lake
      Given the owner adds a lap of "From home"
      When the owner puts "Mirror Lake" on the site
      Then visitors see "From home" only near the lake
      When the owner says the way around "Mirror Lake" is 40 km long
      Then visitors see the laps "Spring lap, Fog lap" around it, 25 km in all
      When the owner says "Not a lap" of "From home"
      And the owner adds a lap of "From home"
      Then visitors see the laps "Spring lap, From home*, Fog lap" around it, 68 km in all

    Scenario: A lap that is a part of its ride only with an outline drawn later
      Given the owner draws "Mirror Lake" from "elsewhere.gpx"
      And the owner adds a lap of "From home"
      When the owner draws "Mirror Lake" from "mirror.gpx"
      And the owner puts "Mirror Lake" on the site
      Then visitors see "From home" only near the lake
      When the owner draws "Mirror Lake" from "elsewhere.gpx"
      Then visitors see the laps "Spring lap, Fog lap" around it, 25 km in all

  Rule: Only photos the owner chose

    Scenario: Photos nobody chose
      Given 3 photos were taken on "Fog lap", and the owner chose 1
      When the owner puts "Mirror Lake" on the site
      Then visitors see 1 photo of "Fog lap"
      And visitors see 0 photos of "Spring lap"

    Scenario: None was chosen
      Given 3 photos were taken on "Fog lap", and the owner chose 0
      When the owner puts "Mirror Lake" on the site
      Then visitors see 0 photos of "Fog lap"

    Scenario: The photos of a lap that is kept off the site
      Given 2 photos were taken on "Fog lap", and the owner chose 2
      And "Fog lap" is kept off the site
      When the owner puts "Mirror Lake" on the site
      Then visitors have no picture of it

    Scenario: A video without a clip
      Given a video was taken on "Fog lap", and the owner chose it
      And the owner puts "Mirror Lake" on the site
      When the site is renewed
      Then a clip is asked for of the video 1

  Rule: What the owner takes away is gone at once, also while other services are down

    Background:
      Given 2 photos were taken on "Fog lap", and the owner chose 2
      And "Fog lap" is not the fastest, because "The gate was closed"
      And the owner puts "Mirror Lake" on the site
      And the other services are out of reach

    Scenario: A lap
      Then visitors see the laps "Spring lap*, Fog lap" around it, 25 km in all
      When the owner says "Not a lap" of "Fog lap"
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      And visitors read nothing of "Fog lap", "2026-10-03" or "The gate was closed"
      And visitors can have none of the pictures there were

    Scenario: A lap, and back
      When the owner says "Not a lap" of "Fog lap"
      And the owner says "It was a lap" of "Fog lap"
      Then visitors see the laps "Spring lap*, Fog lap" around it, 25 km in all

    Scenario: The only laps
      When the owner says "Not a lap" of "Fog lap"
      And the owner says "Not a lap" of "Spring lap"
      Then visitors find no lakes
      And the address "around-mirror-lake" leads nowhere
      When the owner says "It was a lap" of "Spring lap"
      Then visitors see the laps "Spring lap*" around it, 12 km in all

    Scenario: A photo
      When the owner chooses 1 photo of "Fog lap"
      Then visitors see 1 photo of "Fog lap"
      And visitors can have 1 of the 2 pictures there were

    Scenario: The reason of a lap
      Then visitors read "The gate was closed" about "Fog lap"
      When "Fog lap" is not the fastest, because ""
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all
      And visitors read nothing of "The gate was closed", "gate" or "closed"

    Scenario: Its page
      When the owner takes "Mirror Lake" off the site
      Then visitors find no lakes
      And the address "around-mirror-lake" leads nowhere
      And visitors can have none of the pictures there were

    Scenario: It no longer has a page of its own
      When "Mirror Lake" has no page of its own
      Then visitors find no lakes
      And the address "around-mirror-lake" leads nowhere
      And visitors can have none of the pictures there were
      When "Mirror Lake" has a page of its own
      Then visitors find no lakes

    Scenario: The lake
      When the owner removes the lake "Mirror Lake"
      Then visitors find no lakes
      And the address "around-mirror-lake" leads nowhere
      And visitors can have none of the pictures there were

  Rule: What the owner takes away while the worker makes a copy does not come back with it

    Background:
      Given 2 photos were taken on "Fog lap", and the owner chose 2
      And the owner puts "Mirror Lake" on the site

    Scenario: A lap
      Given while the services answer, the owner says "Not a lap" of "Fog lap"
      When the site is renewed
      Then visitors see the laps "Spring lap*" around it, 12 km in all
      And visitors can have none of the pictures there were

    Scenario: A photo
      Given while the services answer, the owner chooses 1 photo of "Fog lap"
      When the site is renewed
      Then visitors see 1 photo of "Fog lap"
      And visitors can have 1 of the 2 pictures there were

    Scenario: Its page
      Given while the services answer, the owner takes "Mirror Lake" off the site
      When the site is renewed
      Then visitors find no lakes
      And visitors can have none of the pictures there were

    Scenario: The page of its own
      Given the owner takes "Mirror Lake" off the site
      And while the services answer, "Mirror Lake" has no page of its own
      When the owner puts "Mirror Lake" on the site
      Then it is refused: "id" is NO_PAGE
      When "Mirror Lake" has a page of its own
      Then visitors find no lakes
      And the address "around-mirror-lake" leads nowhere

    Scenario: The lake, while it is put on the site
      Given the owner takes "Mirror Lake" off the site
      And while the services answer, the owner removes the lake "Mirror Lake"
      When the owner puts "Mirror Lake" on the site
      Then there is no such trip, trail or lake
      And visitors find no lakes

    Scenario: The lake
      Given while the services answer, the owner removes the lake "Mirror Lake"
      When the site is renewed
      Then visitors find no lakes
      And visitors can have none of the pictures there were

  Rule: What visitors see follows the laps

    Scenario: A lap the owner had said was none
      Given the owner puts "Mirror Lake" on the site
      And the owner says "Not a lap" of "Fog lap"
      And the site is renewed
      And the other services are out of reach
      When the owner says "It was a lap" of "Fog lap"
      Then visitors see the laps "Spring lap, Fog lap*" around it, 25 km in all

    Scenario: Another lap
      Given the owner puts "Mirror Lake" on the site
      And the site is renewed
      Then nothing on the site has to be renewed
      Given these rides were recorded:
        | name     | started              | ended                | km |
        | Late lap | 2026-11-01T07:00:00Z | 2026-11-01T07:50:00Z | 12 |
      When the owner adds "Late lap" as a lap around "Mirror Lake"
      And the site is renewed
      Then visitors see the laps "Spring lap, Fog lap*, Late lap" around it, 37 km in all
      And nothing on the site has to be renewed
