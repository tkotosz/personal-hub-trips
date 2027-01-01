Feature: Changing a trail

  Background:
    Given the trail "Silver Way" on foot, with the stages:
      | number | name             | km |
      | 1      | North Gate, Mill | 10 |
      | 2      | Mill, Lake       | 10 |
    And these activities along the trail:
      | id  | name       | sport  | started              | from | to |
      | one | First walk | hiking | 2026-05-01T07:00:00Z | 0    | 10 |
      | two | Next walk  | hiking | 2026-06-01T07:00:00Z | 10   | 20 |
    And the owner says "First walk" is part of the trail

  Rule: The owner may say what the hub cannot know

    Scenario: Name, text and the official length
      When the owner calls the trail "Golden Way", writes "From gate to lake" and says it is 21000 m long
      And the owner opens the trail
      Then the trail is "Golden Way" and has 2 stages and 20 km
      And about it stands "From gate to lake", and that it is officially 21000 m long

    Scenario: What is left out stays
      Given the owner calls the trail "Golden Way", writes "From gate to lake" and says it is 21000 m long
      When the owner takes the official length away
      And the owner opens the trail
      Then about it stands "From gate to lake", and no official length

    Scenario Outline: What can't be
      When the owner changes the trail's <what>
      Then it is refused: "<field>" is <why>

      Examples:
        | what                                  | field          | why       |
        | name to nothing                       | name           | INVALID   |
        | length to less than nothing           | officialMeters | INVALID   |
        | length to around the world            | officialMeters | INVALID   |
        | cover to a photo that is not on it    | coverPhotoId   | NOT_SHOWN |

    Scenario: No such activity
      When the owner says an activity that does not exist is part of the trail
      Then it is refused: "activityId" is NOT_FOUND

  Rule: What was written about an outing stays with it

    Scenario: A note
      When the owner notes "Fog all day" about "First walk"
      And the owner opens the trail
      Then about "First walk" stands "Fog all day"

    Scenario: Taken out by mistake, and put back
      Given the owner notes "Fog all day" about "First walk"
      When the owner says "First walk" is not part of the trail
      And the owner opens the trail
      Then there are no outings
      When the owner says "First walk" is part of the trail
      And the owner opens the trail
      Then about "First walk" stands "Fog all day"

    Scenario: Only about outings
      When the owner notes "Fog all day" about "Next walk"
      Then it is refused: "activityId" is NOT_PART

  Rule: The owner chooses the photos of an outing, and one of them as the cover

    Background:
      Given 4 photos on "First walk", one every 10 minutes
      And the owner opened the trail

    Scenario: Some of them
      When the owner chooses photos 3 and 1 of "First walk"
      And 5 photos on "First walk", one every 15 minutes
      And the owner opens the trail
      Then "First walk" shows the photos after "0, 20" minutes

    Scenario: None
      When the owner chooses no photos of "First walk"
      And the owner opens the trail
      Then "First walk" shows 0 of 4 photos

    Scenario: The cover
      When the owner makes photo 2 the cover of the trail
      And the owner opens the trail
      Then the cover of the trail is photo 2

    Scenario: The cover is a photo of an outing
      Given the owner makes photo 2 the cover of the trail
      And the owner says "First walk" is not part of the trail
      When the owner opens the trail
      Then the trail has no cover
      When the owner makes photo 3 the cover of the trail
      Then it is refused: "coverPhotoId" is NOT_SHOWN

    Scenario: The photo of the cover is gone
      Given the owner makes photo 2 the cover of the trail
      And photo 2 no longer exists
      When the owner opens the trail
      Then the trail has a cover

    Scenario: Photos of its day from before and after it
      Given a photo 300 minutes before "First walk"
      And a photo 600 minutes after "First walk"
      When the owner chooses photos 5 and 6 of "First walk"
      And the owner opens the trail
      Then "First walk" shows 2 of 4 photos

    Scenario: A photo of another day
      Given a photo 1000 minutes after "First walk"
      When the owner chooses photos 1 and 5 of "First walk"
      Then it is refused: "photoIds" is NOT_OF_OUTING

    Scenario: An outing goes on past midnight
      Given a photo 1000 minutes after "First walk"
      And the recording of "First walk" goes until "2026-05-02T03:00:00Z"
      When the owner chooses photos 1 and 5 of "First walk"
      And the owner opens the trail
      Then "First walk" shows 2 of 4 photos

    Scenario: While nobody can say when it ended, it is over with its day
      Given a photo 1000 minutes after "First walk"
      And the recording of "First walk" goes until "2026-05-02T03:00:00Z"
      And recordings cannot be read
      When the owner chooses photos 1 and 5 of "First walk"
      Then it is refused: "photoIds" is NOT_OF_OUTING

    Scenario: While no pictures can be made nothing is chosen
      Given a photo on "First walk" after 100 minutes, at km 5
      And no pictures can be made
      When the owner chooses photos 5 and 1 of "First walk"
      Then it did not work

    Scenario: Photos are taken away also while no pictures can be made
      Given no pictures can be made
      When the owner chooses photos 3 and 1 of "First walk"
      And the owner opens the trail
      Then "First walk" shows 2 of 4 photos

  Rule: The main photo of an outing is a choice of its own, apart from the cover

    Background:
      Given 4 photos on "First walk", one every 10 minutes
      And the owner opened the trail

    Scenario: The cover is not the main photo of its outing
      When the owner makes photo 2 the cover of the trail
      And the owner opens the trail
      Then "First walk" has no main photo

    Scenario: Chosen, and the cover is another
      Given the owner makes photo 2 the cover of the trail
      When the owner makes photo 3 the main one of "First walk"
      And the owner opens the trail
      Then the main photo of "First walk" is photo 3
      And the cover of the trail is photo 2
      And the photos of "First walk" are still the hub's suggestion

    Scenario: Taken back
      Given the owner makes photo 3 the main one of "First walk"
      When the owner takes back the main photo of "First walk"
      And the owner opens the trail
      Then "First walk" has no main photo

    Scenario: Taken off the page, and put back
      Given the owner makes photo 3 the main one of "First walk"
      When the owner chooses photos 1 and 2 of "First walk"
      And the owner opens the trail
      Then "First walk" has no main photo
      When the owner chooses photos 1 and 3 of "First walk"
      And the owner opens the trail
      Then the main photo of "First walk" is photo 3

    Scenario: It comes back with its outing
      Given the owner makes photo 3 the main one of "First walk"
      And the owner says "First walk" is not part of the trail
      When the owner says "First walk" is part of the trail
      And the owner opens the trail
      Then the main photo of "First walk" is photo 3

    Scenario: One that is not on the page
      Given the owner chooses photos 1 and 2 of "First walk"
      When the owner makes photo 3 the main one of "First walk"
      Then it is refused: "photoId" is NOT_OF_OUTING

    Scenario: Only of outings
      When the owner makes photo 3 the main one of "Next walk"
      Then it is refused: "activityId" is NOT_PART

  Rule: A trail whose way was changed is measured anew

    Scenario: Another line
      Given the file "new.gpx" with a trail of the stages:
        | number | name              | km |
        | 1      | North Gate, Tower | 20 |
        | 2      | Tower, Sea        | 10 |
      When the owner draws the trail from "new.gpx"
      And the owner opens the trail
      Then the trail is "Silver Way" and has 2 stages and 30 km
      And the outings are "First walk"
      And no stage is done
      And 10 km of the trail are done

    Scenario: A file that is none leaves it as it was
      When the owner draws the trail from "gone.gpx"
      Then it is refused: "fileId" is NOT_FOUND
      When the owner opens the trail
      Then the trail is "Silver Way" and has 2 stages and 20 km

  Rule: A trail can be removed

    Scenario: Removed
      When the owner removes the trail
      And the owner opens the trail
      Then there is no such trail

    Scenario: Nothing can be changed in one that is gone
      Given the owner removes the trail
      When the owner says "Next walk" is part of the trail
      Then there is no such trail
