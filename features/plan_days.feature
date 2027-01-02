Feature: The days of a plan

  Each day is written down as a whole, with the number it has in the trip.

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"

  Rule: A day is saved as a whole, over the one that was read

    Scenario: A day, and the same day again
      Then day 2 is at version 0, called ""
      When the owner saves day 2:
        | kind  | "RIDE"        |
        | title | "To the mill" |
      Then day 2 is at version 1, called "To the mill"
      When the owner saves day 2:
        | kind | "REST" |
      Then day 2 is at version 2, called ""

    Scenario: Someone else changed it meanwhile
      Given this is planned for day 1:
        | kind  | "RIDE"        |
        | title | "To the mill" |
      When the owner saves day 1, read at version 0:
        | kind  | "RIDE"         |
        | title | "To the tower" |
      Then it is refused at:
        | where   | code    |
        | version | CHANGED |
      And day 1 is at version 1, called "To the mill"

    Scenario: A day the trip does not have
      When the owner saves day 4:
        | kind | "REST" |
      Then it is refused at:
        | where  | code      |
        | number | NOT_FOUND |

    Scenario: A trip that gets shorter keeps the plan of the days it lost
      Given this is planned for day 3:
        | kind  | "RIDE"     |
        | title | "The last" |
      When the owner lets the trip end on 2026-05-02
      And the owner lets the trip end on 2026-05-03
      Then day 3 is at version 1, called "The last"

  Rule: The way of a day comes from a GPX file, in which a ferry is no riding

    Scenario: A file that is in the hub
      Given the hub has the file "mill.gpx", a ride of 0-10, 15-20 km
      When the owner saves day 1:
        | kind  | "RIDE"                 |
        | route | {"fileId": "mill.gpx"} |
      Then the way of day 1 is 15 km, 150 m up, from the file "mill.gpx"
      And its line has 32 points, the last one at 15 km

    Scenario: A new file goes into the hub as it is
      When the owner saves day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
      Then the way of day 1 is 10 km, 100 m up, from the file "mill.gpx"
      And the trip's folder in the hub has "mill.gpx", the ride of 0-10 km

    Scenario: What is given beside the file counts
      When the owner saves day 1:
        | kind  | "RIDE"                                                                                  |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10", "distanceMeters": 12000, "climbMeters": 90} |
      Then the way of day 1 is 12 km, 90 m up, from the file "mill.gpx"

    Scenario: Nothing goes into the hub when there is a mistake
      When the owner saves day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
        | night | {"text": "By the lake"}                       |
      Then it is refused at:
        | where          | code    |
        | day.night.name | MISSING |
      And nothing was put into the hub

    Scenario: Two ways with files of the same name: each has its own
      Given this is planned for day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
      And this is planned for day 1:
        | kind  | "RIDE"                       |
        | route | {"fileName": "day one.gpx"} |
      When the owner saves day 2:
        | kind     | "RIDE"                                                                                |
        | route    | {"fileName": "mill.gpx", "gpx": "GPX 0-20"}                                         |
        | versions | [{"name": "Long", "route": {"fileName": "mill.gpx", "gpx": "GPX 0-30"}}] |
      Then the file of day 1 is the ride of 0-10 km
      And the way of day 1 is 10 km, 100 m up, from the file "day one.gpx"
      And the file of day 2 is the ride of 0-20 km
      And the file of day 2, version 0, is the ride of 0-30 km
      And the way of day 2 is 20 km, 200 m up, from the file "mill.gpx"

    Scenario: A day gets another file of the same name, and the one before stays in the hub
      Given this is planned for day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
      When the owner saves day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-20"} |
      Then the way of day 1 is 20 km, 200 m up, from the file "mill.gpx"
      And the file of day 1 is the ride of 0-20 km
      And the trip's folder in the hub has "mill.gpx", the ride of 0-10 km
      And the trip's folder in the hub has "mill (2).gpx", the ride of 0-20 km

    Scenario: The same file again is not kept twice
      Given this is planned for day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
      When the owner saves day 1:
        | kind  | "RIDE"                                        |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10"} |
      Then the trip's folder in the hub has 1 file

    Scenario Outline: A file no way can be drawn from is kept with the line that is given beside it
      Given the hub has the file "walk.gpx", a ride of 0-10 km without heights
      When the owner saves day 1:
        | kind  | "HIKE"                                                                                                                                       |
        | route | {<file>, "line": "_p~iF~ps\|U", "alongMeters": [0], "heights": [5], "distanceMeters": 9000, "climbMeters": 80} |
      Then the way of day 1 is 9 km, 80 m up, from the file "walk.gpx"
      And the file of day 1 is the ride of 0-10 km without heights

      Examples:
        | file                                                            |
        | "fileId": "walk.gpx"                                            |
        | "fileName": "walk.gpx", "gpx": "GPX 0-10 without heights" |

    Scenario: A file goes with a line that can't say how long it is
      When the owner saves day 1:
        | kind  | "HIKE"                                                                            |
        | route | {"fileName": "walk.gpx", "gpx": "GPX 0-10 without heights", "line": ""} |
      Then it is refused at:
        | where                    | code    |
        | day.route.distanceMeters | MISSING |
        | day.route.climbMeters    | MISSING |

    Scenario Outline: What is no way
      Given the hub has the file "mill.gpx", a ride of 0-10 km
      When the owner saves day 1:
        | kind  | "RIDE"  |
        | route | <route> |
      Then it is refused at:
        | where             | code   |
        | day.route.<where> | <code> |

      Examples:
        | route                                                                            | where          | code        |
        | {"fileId": "none"}                                                               | fileId         | NOT_FOUND   |
        | {"gpx": "<gpx>", "fileName": "a"}                                                | gpx            | NO_GPX      |
        | {"gpx": "GPX 0-10"}                                                              | fileName       | MISSING     |
        | {"gpx": "GPX 0-10 without heights", "fileName": "a"}                            | gpx            | NO_HEIGHTS  |
        | {"gpx": "<gpx>", "fileName": "a", "line": "", "distanceMeters": 5, "climbMeters": 1} | gpx        | NO_GPX      |
        | {"gpx": "GPX 0-10", "fileName": "a/b"}                                           | fileName       | INVALID     |
        | {"fileId": "mill.gpx", "distanceMeters": 0.5, "climbMeters": -1}                 | climbMeters    | INVALID     |
        | {"distanceMeters": 5, "climbMeters": 1, "line": "_p~iF~ps\|U", "heights": [1]}   | line           | NOT_AS_MANY |
        | {"distanceMeters": 5, "climbMeters": 1, "line": "no line", "heights": [1]}       | line           | INVALID     |
        | {"distanceMeters": 5, "climbMeters": 1, "alongMeters": [1]}                      | line           | MISSING     |
        | {"fileId": "mill.gpx", "unpaved": [{"fromMeters": 5, "toMeters": 3}]}            | unpaved.0.toMeters | INVALID |

  Rule: A way keeps its line and its file until it is given another

    Background:
      Given this is planned for day 1:
        | kind  | "RIDE"                                                                                           |
        | route | {"fileName": "mill.gpx", "gpx": "GPX 0-10", "facts": [{"name": "Gravel", "value": "A little"}]} |

    Scenario: The rest of the day is changed
      When the owner saves day 1:
        | kind  | "RIDE"                                                      |
        | title | "To the mill"                                               |
        | route | {"facts": [{"name": "Bridges", "value": "Three of them"}]} |
      Then the way of day 1 is 10 km, 100 m up, from the file "mill.gpx"
      And its line has 21 points, the last one at 10 km
      And the way of day 1 still has "Bridges"

    Scenario: It is drawn again
      Given the hub has the file "other.gpx", a ride of 0-20 km
      When the owner draws day 1 from "other.gpx"
      Then the way of day 1 is 20 km, 200 m up, from the file "other.gpx"
      And the way of day 1 still has "Gravel"

    Scenario: A day nothing was planned for is a ride once it has a way
      Given the hub has the file "other.gpx", a ride of 0-20 km
      And this is planned for day 3:
        | kind | "HIKE" |
      When the owner draws day 2 from "other.gpx"
      And the owner draws day 3 from "other.gpx"
      Then day 2 is a "RIDE"
      And day 3 is a "HIKE"

    Scenario: The line and the file are taken away
      When the owner saves day 1:
        | kind  | "RIDE"                                                                   |
        | route | {"line": "", "fileId": "", "distanceMeters": 9000, "climbMeters": 80} |
      Then the way of day 1 is 9 km, 80 m up, from no file
      And day 1 has no line

  Rule: A day can go in more than one way, and one of them is the plan

    Background:
      Given this is planned for day 1:
        | kind     | "RIDE"                                                                                                                                                                  |
        | route    | {"fileName": "mill.gpx", "gpx": "GPX 0-10"}                                                                                                                           |
        | versions | [{"name": "Early", "times": [{"at": 480, "what": "Off"}]}, {"name": "Late", "goesWith": [{"day": 2, "version": 1}, {"day": 3, "version": 1}]}] |
      And this is planned for day 2:
        | kind     | "RIDE"                                 |
        | versions | [{"name": "North"}, {"name": "South"}] |

    Scenario: Another one is chosen, and what goes with it
      When the owner chooses version 1 of day 1
      Then on day 1 version 1 is chosen
      And on day 2 version 1 is chosen
      And on day 3 version 0 is chosen

    Scenario: One that is not there
      When the owner chooses version 2 of day 1
      Then it is refused at:
        | where   | code      |
        | version | NOT_FOUND |

    Scenario: One with a way of its own, kept by its name
      Given the hub has the file "late.gpx", a ride of 0-30 km
      When the owner draws day 1, version 1, from "late.gpx"
      And the owner saves day 1:
        | kind     | "RIDE"                                     |
        | versions | [{"name": "Late", "route": {"facts": []}}] |
      Then the way of day 1, version 0, is 30 km, 300 m up, from the file "late.gpx"

    Scenario: Drawing what is not there
      Given the hub has the file "late.gpx", a ride of 0-30 km
      When the owner draws day 1, version 2, from "late.gpx"
      Then it is refused at:
        | where   | code      |
        | version | NOT_FOUND |
      When the owner draws day 1 from "none.gpx"
      Then it is refused at:
        | where  | code      |
        | fileId | NOT_FOUND |
      When the owner draws day 9 from "late.gpx"
      Then it is refused at:
        | where  | code      |
        | number | NOT_FOUND |

    Scenario: What stands along a way is kept in its order, whatever order it is given in
      When the owner saves day 2:
        | kind   | "RIDE" |
        | route  | {"distanceMeters": 90000, "climbMeters": 80, "points": [{"alongMeters": 40000, "kind": "WATER", "name": "Mill well", "latitude": 10, "longitude": 20}, {"alongMeters": 12000, "kind": "WATER", "name": "Gate well", "latitude": 10, "longitude": 20}, {"alongMeters": 40000, "kind": "SHOP", "name": "Mill shop", "latitude": 10, "longitude": 20}]} |
        | backup | {"title": "Around the bay", "legs": [{"minutes": 40, "ferry": "The small one", "departures": [900, 420, 660]}]} |
      Then along the way of day 2 are "Gate well, Mill well, Mill shop"
      And the ferry around on day 2 leaves at "420, 660, 900"

    Scenario: Times that can't be
      When the owner saves day 1:
        | kind     | "RIDE"                                                                                                                                                         |
        | versions | [{"name": "Early", "times": [{"at": 480, "what": "Off"}, {"at": 600, "what": "Ferry", "kind": "FIXED", "beThereBy": 610, "leaveFrom": 1}, {"at": 5000, "what": "Home"}]}] |
        | chosen   | 1                                                                                                                                                              |
      Then it is refused at:
        | where                          | code    |
        | day.versions.0.times.1.beThereBy | INVALID |
        | day.versions.0.times.2.at        | INVALID |
        | day.versions.0.times.1.leaveFrom | INVALID |
        | day.chosen                       | INVALID |

  Rule: A day says what to look out for, how one gets there, and where more is written about it

    Scenario: Said, and left out again
      When the owner saves day 1:
        | kind     | "HIKE"                                                                                                                                                                                                                                                                                                                                                                                             |
        | warnings | [{"what": "No water on the way", "note": "Fill up **at the gate**"}, {"what": "The shop closes at noon"}]                                                                                                                                                                                                                                                                                          |
        | drives   | [{"name": "To the start", "by": "TRAIN", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "minutes": 50, "distanceMeters": 42000.5, "line": "_p~iF~ps\|U_ulLnnqC"}, {"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}]}] |
        | links    | [{"name": "The stage", "url": "https://stage.example/1"}]                                                                                                                                                                                                                                                                                                                                          |
      Then day 1 says:
        | warnings | [{"what": "No water on the way", "note": "Fill up **at the gate**"}, {"what": "The shop closes at noon", "note": null}]                                                                                                                                                                                                                                                                                                                                                                                                              |
        | drives   | [{"name": "To the start", "by": "TRAIN", "stops": [{"name": "Silverton", "what": null, "latitude": 10.0, "longitude": 20.0}, {"name": "Mill yard", "what": null, "latitude": 10.5, "longitude": 20.5}], "minutes": 50, "distanceMeters": 42000.5, "line": "_p~iF~ps\|U_ulLnnqC"}, {"name": "Home", "by": "CAR", "stops": [{"name": "Silverton", "what": null, "latitude": 10.0, "longitude": 20.0}, {"name": "Mill yard", "what": null, "latitude": 10.5, "longitude": 20.5}], "minutes": null, "distanceMeters": null, "line": ""}] |
        | links    | [{"name": "The stage", "url": "https://stage.example/1", "note": null}]                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
      When the owner saves day 1:
        | kind | "HIKE" |
      Then day 1 says:
        | warnings | [] |
        | drives   | [] |
        | links    | [] |

    Scenario: A sight on the way, and one for after the hike
      When the owner saves day 1:
        | kind   | "HIKE"                                                                                |
        | sights | [{"name": "The mill", "alongMeters": 4200, "offMeters": 150}, {"name": "The baths"}] |
      Then day 1 has the sights:
        | name      | along | off |
        | The mill  | 4200  | 150 |
        | The baths |       |     |

    Scenario Outline: What can't be
      When the owner saves day 1:
        | kind    | "HIKE"  |
        | <field> | <value> |
      Then it is refused at:
        | where       | code   |
        | day.<where> | <code> |

      Examples:
        | field    | value                                                                                                                                                                     | where                      | code    |
        | warnings | [{"note": "At the gate"}]                                                                                                                                                 | warnings.0.what            | MISSING |
        | warnings | [{"what": " "}]                                                                                                                                                           | warnings.0.what            | MISSING |
        | warnings | [{"what": "Hunters", "note": "<b>All day</b>"}]                                                                                                                           | warnings.0.note            | NO_HTML |
        | drives   | [{"name": "", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}]}]                             | drives.0.name              | MISSING |
        | drives   | [{"name": "Home"}]                                                                                                                                                        | drives.0.stops             | TOO_FEW |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}]}]                                                                                     | drives.0.stops             | TOO_FEW |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"latitude": 10, "longitude": 20}]}]                                                  | drives.0.stops.1.name      | MISSING |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "longitude": 20}]}]                                             | drives.0.stops.1.latitude  | MISSING |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 91, "longitude": 20}]}]                             | drives.0.stops.1.latitude  | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10, "longitude": -181}]}]                           | drives.0.stops.1.longitude | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "minutes": -1}]          | drives.0.minutes           | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "by": "BALLOON"}]        | drives.0.by                | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "distanceMeters": -0.5}] | drives.0.distanceMeters    | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "line": "no line"}]      | drives.0.line              | INVALID |
        | drives   | [{"name": "Home", "stops": [{"name": "Silverton", "latitude": 10, "longitude": 20}, {"name": "Mill yard", "latitude": 10.5, "longitude": 20.5}], "line": "_ibE_seK"}]     | drives.0.line              | INVALID |
        | links    | [{"url": "https://stage.example/1"}]                                                                                                                                      | links.0.name               | MISSING |
        | links    | [{"name": "The stage"}]                                                                                                                                                   | links.0.url                | MISSING |
        | links    | [{"name": "The stage", "url": "ftp://stage.example/1"}]                                                                                                                   | links.0.url                | INVALID |
        | sights   | [{"name": "The mill", "alongMeters": -1}]                                                                                                                                 | sights.0.alongMeters       | INVALID |
        | sights   | [{"name": "The mill", "alongMeters": 10, "offMeters": -1}]                                                                                                                | sights.0.offMeters         | INVALID |

  Rule: A sight keeps its picture until it is given another

    Scenario: Kept, changed and taken away
      Given this is planned for day 1:
        | kind   | "RIDE"                                                                                                                                                                   |
        | sights | [{"name": "The mill", "picture": "a picture of a mill"}, {"name": "The tower", "picture": "a picture of a tower"}, {"name": "The lake", "picture": "a picture of a lake"}] |
      When the owner saves day 1:
        | kind   | "RIDE"                                                                                                                      |
        | sights | [{"name": "The lake"}, {"name": "The mill", "picture": "a picture of its wheel"}, {"name": "The tower", "picture": ""}] |
      Then the sights of day 1 are:
        | name      | picture   |
        | The lake  | a lake    |
        | The mill  | its wheel |
        | The tower |           |

    Scenario: What is no picture
      When the owner saves day 1:
        | kind   | "RIDE"                                       |
        | sights | [{"name": "The mill", "picture": "a mill"}] |
      Then it is refused at:
        | where                | code    |
        | day.sights.0.picture | INVALID |
