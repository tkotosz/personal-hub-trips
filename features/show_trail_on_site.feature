Feature: A trail on the owner's site

  Background:
    Given it is "2026-12-16T08:00:00Z"
    And the trail "Silver Way" on foot, with the stages:
      | number | name             | km |
      | 1      | North Gate, Mill | 10 |
      | 2      | Mill, Lake       | 10 |
      | 3      | Lake, South Gate | 20 |
    And these activities along the trail:
      | id    | name        | sport  | started              | from | to |
      | one   | First walk  | hiking | 2026-12-01T07:00:00Z | 0    | 10 |
      | two   | Second walk | hiking | 2026-12-14T07:00:00Z | 10   | 15 |
      | three | Third walk  | hiking | 2026-12-15T07:00:00Z | 15   | 20 |
      | other | Other walk  | hiking | 2026-12-02T07:00:00Z | 20   | 30 |
    And 2 photos on "First walk", one every 30 minutes
    And the owner says "First walk" is part of the trail
    And the owner says "Second walk" is part of the trail
    And the owner says "Third walk" is part of the trail
    And the owner notes "Fog until noon." about "First walk"
    And the owner opened the trail
    And the owner says that "Lantern Club" made the trail, with the website "https://lanterns.example.org/"

  Rule: Who made the trail is always named

    Scenario: The owner says who
      Then the page of the trail says that nobody made it
      When the owner puts the trail on the site
      Then visitors read that "Lantern Club" made the trail, with the website "https://lanterns.example.org/"
      And the page of the trail says that "Lantern Club" made it

    Scenario: The owner does not say
      Given the owner does not say who made the trail
      When the owner puts the trail on the site
      Then it is refused: "source" is SOURCE_NEEDED
      And visitors find nothing

    Scenario: It is kept, also while the trail is off the site
      Given the owner puts the trail on the site
      And the owner does not say who made the trail
      When the owner puts the trail on the site without notes
      Then visitors read that "Lantern Club" made the trail, with the website "https://lanterns.example.org/"
      When the owner takes the trail off the site
      Then the page of the trail says that "Lantern Club" made it
      When the owner puts the trail on the site
      Then visitors read that "Lantern Club" made the trail, with the website "https://lanterns.example.org/"

    Scenario: Another one, at once
      Given the owner puts the trail on the site
      When the owner says that " Friends of the Way " made the trail, with the website "https://friends.example.org"
      And the owner puts the trail on the site
      Then visitors read that "Friends of the Way" made the trail, with the website "https://friends.example.org"
      And visitors read nothing of "Lantern Club"

    Scenario Outline: What names nobody
      Given the owner puts the trail on the site
      When the owner says that "<name>" made the trail, with the website "<website>"
      And the owner puts the trail on the site
      Then it is refused: "source" is INVALID_SOURCE
      And visitors read that "Lantern Club" made the trail, with the website "https://lanterns.example.org/"

      Examples:
        | name    | website                           |
        |         | https://friends.example.org       |
        | Friends | http://friends.example.org        |
        | Friends | https://me:pw@friends.example.org |

  Rule: How far it is, is measured on the outings that may be seen

    Scenario: An outing of yesterday is no part of it yet
      When the owner puts the trail on the site
      Then visitors find "silver-way-2026"
      And visitors see the outings "First walk, Second walk" and 15 km done
      And for visitors the trail goes on, 1 of its 3 stages is done
      And visitors read "Fog until noon." about the outing 1
      And visitors see 2 photos of outing 1
      Given it is "2026-12-17T00:00:00Z"
      When the site is renewed
      Then visitors see the outings "First walk, Second walk, Third walk" and 20 km done
      And for visitors the trail goes on, 2 of its 3 stages are done

    Scenario: An outing with a pause ends when its recording ends
      Given "Third walk" was recorded until "2026-12-16T10:00:00Z"
      And it is "2026-12-17T09:59:59Z"
      When the owner puts the trail on the site
      Then visitors see the outings "First walk, Second walk" and 15 km done
      Given it is "2026-12-17T10:00:00Z"
      When the site is renewed
      Then visitors see the outings "First walk, Second walk, Third walk" and 20 km done

    Scenario: Photos that came after the owner opened the trail
      Given 4 photos on "First walk", one every 20 minutes
      When the owner puts the trail on the site
      Then visitors see 2 photos of outing 1

    Scenario: A video the owner chose before there were clips
      Given a video on "First walk" after 45 minutes
      And the owner chooses photos 1 and 3 of "First walk"
      And its video was chosen before there were clips
      And the owner puts the trail on the site
      When the site is renewed
      Then a clip is asked for of the video 3

    Scenario: The hub suggests others while the owner has the page open
      Given 12 photos on "First walk", one every 12 minutes
      And the trail is put together anew, without the owner looking
      When the owner puts the trail on the site
      Then visitors see 1 photo of outing 1

    Scenario: The app does not say which photos the page shows
      Given the app does not say which photos the page shows
      When the owner puts the trail on the site
      Then visitors see 0 photos of outing 1

    Scenario: While a recording cannot be read, nobody knows when its outing ended
      Given these activities along the trail:
        | id   | name        | sport  | started              | from | to |
        | four | Fourth walk | hiking | 2026-12-13T07:00:00Z | 15   | 20 |
      And the owner says "Fourth walk" is part of the trail
      And recordings cannot be read
      When the owner puts the trail on the site
      Then visitors see the outings "First walk, Second walk" and 15 km done
      When recordings can be read again
      And the site is renewed
      Then visitors see the outings "First walk, Fourth walk, Second walk" and 20 km done

    Scenario: What the owner was asked about is not said
      When the owner puts the trail on the site
      Then visitors read nothing of "Other walk"

    Scenario: A trail nothing was done of yet
      Given the trail "Golden Way" on foot, with the stages:
        | number | name       | km |
        | 1      | Lake, Hill | 10 |
      When the owner puts the trail on the site
      Then visitors find "golden-way"
      And for visitors the trail is still ahead

    Scenario: Another line
      Given the owner puts the trail on the site
      And the file "shorter.gpx" with a trail of the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 10 |
        | 2      | Mill, Hill       | 6  |
      And the other services are out of reach
      When the owner draws the trail from "shorter.gpx"
      Then visitors see the outings "First walk, Second walk" and 16 km done

  Rule: What the owner takes away is gone at once, also while other services are down

    Background:
      Given the owner puts the trail on the site
      And the other services are out of reach

    Scenario: An outing
      When the owner says "First walk" is not part of the trail
      Then visitors see the outings "Second walk" and 5 km done
      And visitors can have 0 pictures of the 2 there were

    Scenario: A photo
      When the owner chooses photos 1 and 1 of "First walk"
      Then visitors see 1 photo of outing 1
      And visitors can have 1 picture of the 2 there were

    Scenario: The main photo of an outing
      When the owner makes photo 2 the main one of "First walk"
      Then visitors see photo 2 of outing 1 as its main one
      When the owner chooses photos 1 and 1 of "First walk"
      Then visitors see no photo of outing 1 as its main one

    Scenario: A note
      When the owner notes "" about "First walk"
      Then visitors read nothing about the outing 1

    Scenario: All notes, and who made it is another
      Given the owner says that "Friends of the Way" made the trail, with the website "https://friends.example.org"
      When the owner puts the trail on the site without notes
      Then the owner reads that the rest follows
      And visitors read nothing about the outing 1
      And visitors read that "Friends of the Way" made the trail, with the website "https://friends.example.org"
      And visitors see the outings "First walk, Second walk" and 15 km done

    Scenario: The trail
      When the owner removes the trail
      Then visitors find nothing
      And visitors can have 0 pictures of the 2 there were
