Feature: Changing a trip

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"

  Rule: What the owner wrote stays until they change it

    Scenario: Another name and a text
      When the owner calls the trip "Golden Coast"
      And the owner writes "Three days of sun." about the trip
      And the owner opens the trip
      Then the trip is called "Golden Coast" and says "Three days of sun."

    Scenario: A note, and its title taken away again
      Given these activities:
        | id   | name       | sport   | started              | minutes | km |
        | ride | Coast road | cycling | 2026-05-01T09:00:00Z | 120     | 40 |
      And the owner calls day 1 "The sea"
      When the owner notes "Wind all day." on day 1
      And the owner calls day 1 ""
      And the owner opens the trip
      Then day 1 is called "Coast road" and is a day of cycling
      And day 1 says "Wind all day."

    Scenario: A day that goes and comes back keeps its note
      Given the owner notes "Rain." on day 3
      When the owner lets the trip end on 2026-05-02
      Then the trip has the days "2026-05-01, 2026-05-02"
      When the owner lets the trip end on 2026-05-03
      And the owner opens the trip
      Then day 3 says "Rain."

    Scenario: In another time zone photos are suggested again
      Given 3 photos on 2026-05-01, one every 60 minutes from 22:30
      And the owner opened the trip
      When the owner moves the trip to the time zone "Asia/Tokyo"
      And the owner opens the trip
      Then day 1 shows 0 of 0 photos
      And day 2 shows 3 of 3 photos

  Rule: Days off are approved for the dates they were asked for

    Background:
      Given this is planned for the trip:
        | daysOff            | [1, 3] |
        | areDaysOffApproved | true   |

    Scenario: On other dates they have to be asked for again
      When the owner moves the trip to the days from 2026-05-08 to 2026-05-10
      Then the plan says:
        | daysOff            | [1, 3] |
        | areDaysOffApproved | false  |

    Scenario: With another last day, too
      When the owner lets the trip end on 2026-05-04
      Then the plan says:
        | areDaysOffApproved | false |

    Scenario: The same dates again
      When the owner calls the trip "Golden Coast" and lets it end on 2026-05-03
      Then the plan says:
        | areDaysOffApproved | true |

    Scenario: Without days off there is nothing to ask for
      Given this is planned for the trip:
        | daysOff | [] |
      When the owner moves the trip to the days from 2026-05-08 to 2026-05-10
      Then the plan says:
        | areDaysOffApproved | true |

  Rule: A change that is none changes nothing

    Scenario: A name with a wrong day
      When the owner calls the trip "Golden Coast" and lets it end on 2026-04-01
      Then it is refused: "to" is BEFORE_START
      When the owner opens the trip
      Then the trip is called "Silver Coast"

    Scenario: A note for a day the trip does not have
      When the owner notes "Rain." on 2026-05-04
      Then it is refused: "day" is NOT_IN_TRIP

    Scenario: A title that is too long
      When the owner calls day 1 a name of 201 characters
      Then it is refused: "title" is TOO_LONG

    Scenario: Another trip than there is
      Given the owner removes the trip
      When the owner calls the trip "Golden Coast"
      Then there is no such trip
      When the owner removes the trip
      Then there is no such trip
