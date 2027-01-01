Feature: What is planned for a trip as a whole

  A trip gets a plan with the first thing that is said about it. A plan is given in parts: what is left out stays.

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"

  Rule: A trip that is only a name and its days is not planned yet

    Scenario: Nothing was said
      Then nothing is planned for the trip
      And the plan says:
        | areDatesSettled | true  |
        | todos           | []    |
        | isOnSite        | false |

    Scenario: One that comes from saved places
      When the owner makes the trip "Lantern Hills" from the ideas "idea-1, idea-2"
      Then the trip is planned
      And the plan says:
        | ideaIds         | ["idea-1", "idea-2"] |
        | areDatesSettled | false                |

    Scenario: An idea without an id
      When the owner makes the trip "Lantern Hills" from the ideas "idea-1, "
      Then it is refused at:
        | where     | code    |
        | ideaIds.1 | MISSING |

  Rule: What is given changes, what is left out stays

    Scenario: One thing after the other
      When the owner changes the plan:
        | summary | "From the gate to the mill" |
        | color   | "#45c4e6"                   |
        | daysOff | [3, 1, 3]                   |
        | pack    | ["A lamp"]                  |
      And the owner changes the plan:
        | sleep   | "Tent" |
        | pack    | []     |
        | summary | null   |
      Then the trip is planned
      And the plan says:
        | summary | null      |
        | color   | "#45c4e6" |
        | sleep   | "Tent"    |
        | daysOff | [1, 3]    |
        | pack    | []        |

    Scenario: What changed in it, the latest first
      When the owner changes the plan:
        | log | [{"day": "2026-01-05", "text": "The dates"}, {"day": "2026-02-01", "text": "The **ferry**"}] |
      Then the plan says:
        | log | [{"day": "2026-02-01", "text": "The **ferry**"}, {"day": "2026-01-05", "text": "The dates"}] |

    Scenario: An outing on a trail
      Given the trail "Silver Way" on foot, with the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 10 |
      When the trip is planned on the stages "1" of the trail
      Then the plan is an outing on "Silver Way"
      And the plan says:
        | stages | [1] |
      When the owner changes the plan:
        | trailId | null |
      Then the plan says:
        | trailId | null |
        | stages  | []   |

    Scenario: Stages the line of the trail does not have yet
      Given the trail "Silver Way" on foot, with the stages:
        | number | name             | km |
        | 1      | North Gate, Mill | 10 |
      When the trip is planned on the stages "1, 2" of the trail
      Then the plan says:
        | stages | [1, 2] |

    Scenario: Stages without a trail
      When the owner changes the plan:
        | stages | [1] |
      Then it is refused at:
        | where  | code      |
        | stages | NOT_FOUND |

    Scenario: When it could be instead
      When the owner changes the plan:
        | otherDates | [{"from": "2026-05-15", "to": "2026-05-17", "note": "When it rains"}, {"from": "2026-06-02", "to": "2026-06-01"}] |
      Then it is refused at:
        | where           | code         |
        | otherDates.1.to | BEFORE_START |
      When the owner changes the plan:
        | otherDates | [{"from": "2026-05-15", "to": "2026-05-17", "note": "When it rains"}] |
      Then the plan says:
        | otherDates | [{"from": "2026-05-15", "to": "2026-05-17", "note": "When it rains"}] |

  Rule: To-dos are ticked one by one

    Scenario: Done, and not done after all
      Given this is planned for the trip:
        | todos | [{"what": "Book the ferry", "due": "2026-03-01", "isHard": true}, {"what": "Buy a lamp"}] |
      When the owner says "Buy a lamp" is done
      Then "Buy a lamp" is a thing that is done
      And "Book the ferry" is not a thing that is done
      When the owner says "Buy a lamp" is not done
      Then "Buy a lamp" is not a thing that is done

    Scenario: One that is not there
      When the owner says "Sell the lamp" is done
      Then it is refused at:
        | where  | code      |
        | todoId | NOT_FOUND |
      And nothing is planned for the trip

  Rule: Files that belong to the plan are in the hub

    Scenario: One that is there, and a new line of the whole trip
      When the owner changes the plan:
        | files | [{"name": "Ticket", "note": "For [both](https://ferry.example)", "fileId": "ticket-1"}, {"name": "All of it", "gpx": "GPX 0-10"}] |
      Then the trip's folder in the hub has "All of it.gpx", the ride of 0-10 km

    Scenario: Without a file, the one of this name stays
      Given this is planned for the trip:
        | files | [{"name": "Ticket", "fileId": "ticket-1"}] |
      When the owner changes the plan:
        | files | [{"name": "Ticket", "note": "Printed"}] |
      Then the plan says:
        | files | [{"name": "Ticket", "note": "Printed", "fileId": "ticket-1"}] |

    Scenario: One without a file
      When the owner changes the plan:
        | files | [{"name": "Ticket"}, {"name": "Ticket", "gpx": "no GPX"}] |
      Then it is refused at:
        | where          | code    |
        | files.0.fileId | MISSING |
        | files.1.gpx    | NO_GPX  |
        | files.1.name   | TWICE   |
      And nothing was put into the hub

  Rule: Everything that is wrong is said at once, and nothing is kept

    Scenario: Many mistakes
      When the owner changes the plan:
        | summary | 5                                                                             |
        | color   | "blue"                                                                        |
        | daysOff | [1, 4]                                                                        |
        | todos   | [{"what": "Book"}, {"due": "soon", "phone": "call me"}, {"what": "x", "a": 1}] |
        | open    | [{"what": "See [this](javascript:alert)", "note": "<b>Bold</b>"}]             |
        | trailId | "0198c2a0-0000-4000-8000-000000000001"                                        |
        | sunny   | true                                                                          |
      Then it is refused at:
        | where         | code         |
        | todos.1.what  | MISSING      |
        | todos.1.due   | INVALID      |
        | todos.1.phone | INVALID      |
        | todos.2.a     | UNKNOWN      |
        | summary       | INVALID      |
        | color         | INVALID      |
        | daysOff.1     | INVALID      |
        | open.0.what   | INVALID_LINK |
        | open.0.note   | NO_HTML      |
        | trailId       | NOT_FOUND    |
        | sunny         | UNKNOWN      |
      And nothing is planned for the trip

    Scenario: A trip that is not there
      When the owner changes the plan of a trip that is not there
      Then there is no such trip
