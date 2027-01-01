Feature: A whole plan from one document

  A plan that was made elsewhere comes in at once: the trip, what is planned for it as a whole, and its days.

  Scenario: It makes the trip
    When a trip is made from the document:
      """
      {
        "trip": {"name": "Silver Coast", "from": "2026-05-01", "to": "2026-05-03", "timeZone": "Europe/London"},
        "plan": {"sleep": "Tent", "todos": [{"what": "Book the ferry"}]},
        "days": [
          {"number": 1, "kind": "RIDE", "title": "To the mill", "route": {"fileName": "mill.gpx", "gpx": "GPX 0-10"}},
          {"number": 3, "kind": "TRAVEL", "title": "Home"}
        ]
      }
      """
    Then there is the trip "Silver Coast" from "2026-05-01" to "2026-05-03"
    And the plan says:
      | sleep | "Tent" |
    And day 1 is at version 1, called "To the mill"
    And the way of day 1 is 10 km, 100 m up, from the file "mill.gpx"
    And the trip's folder in the hub has "mill.gpx", the ride of 0-10 km
    And day 2 is at version 0, called ""
    And day 3 is at version 1, called "Home"

  Scenario: It fills in a trip that is there and not planned yet
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
    When the trip is filled in from the document:
      """
      {"plan": {"sleep": "Tent"}, "days": [{"number": 2, "kind": "REST", "title": "By the lake"}]}
      """
    Then there is the trip "Silver Coast" from "2026-05-01" to "2026-05-03"
    And the plan says:
      | sleep | "Tent" |
    And day 2 is at version 1, called "By the lake"

  Rule: One that is planned already is changed only when that is said

    Background:
      Given this document made a trip:
        """
        {
          "trip": {"name": "Silver Coast", "from": "2026-05-01", "to": "2026-05-03", "timeZone": "Europe/London"},
          "plan": {"sleep": "Tent", "people": "Ada"},
          "days": [{"number": 1, "kind": "RIDE", "title": "One"}, {"number": 2, "kind": "RIDE", "title": "Two"}]
        }
        """

    Scenario: By mistake
      When the trip is filled in from the document:
        """
        {"plan": {"sleep": "Rooms"}}
        """
      Then it is refused at:
        | where | code    |
        |       | PLANNED |
      And the plan says:
        | sleep | "Tent" |

    Scenario: On purpose: what is not in the document stays
      When the trip is filled in again from the document:
        """
        {
          "trip": {"name": "Silver Coast", "from": "2026-05-01", "to": "2026-05-03", "timeZone": "Europe/London"},
          "plan": {"sleep": "Rooms"},
          "days": [{"number": 2, "kind": "REST", "title": "By the lake"}]
        }
        """
      Then the plan says:
        | sleep  | "Rooms" |
        | people | "Ada"   |
      And day 1 is at version 1, called "One"
      And day 2 is at version 2, called "By the lake"

    Scenario: A document of another trip
      When the trip is filled in again from the document:
        """
        {"trip": {"name": "Silver Coast", "from": "2026-05-02", "to": "2026-05-03"}, "plan": {"sleep": "Rooms"}}
        """
      Then it is refused at:
        | where     | code          |
        | trip.from | NOT_THE_TRIPS |

  Rule: A document with a mistake makes nothing

    Scenario: Everything that is wrong is said at once
      When a trip is made from the document:
        """
        {
          "trip": {"name": "", "from": "2026-05-01", "to": "2026-04-03", "timeZone": "Silverland"},
          "plan": {"color": "blue"},
          "days": [
            {"number": 1, "kind": "RIDE", "route": {"fileName": "mill.gpx", "gpx": "GPX 0-10"}},
            {"number": 1, "kind": "SWIM"},
            {"kind": "REST", "sunny": true}
          ],
          "version": 2
        }
        """
      Then it is refused at:
        | where         | code         |
        | trip.name     | MISSING      |
        | trip.to       | BEFORE_START |
        | trip.timeZone | INVALID      |
        | plan.color    | INVALID      |
        | days.1.kind   | INVALID      |
        | days.2.number | MISSING      |
        | days.2.sunny  | UNKNOWN      |
        | days.1.number | TWICE        |
        | version       | UNKNOWN      |
      And no trip was made
      And nothing was put into the hub

    Scenario: No object at all
      When a trip is made from the document:
        """
        [1, 2]
        """
      Then it is refused at:
        | where | code    |
        |       | INVALID |
      And no trip was made
