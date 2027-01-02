Feature: The places of a planned day

  The GPX file of a day is the only source of its way and of the places along it: each is where it really is. Where the
  way passes a place is worked out.

  Background:
    Given the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
    And the file "mill.gpx" goes from km 0 to 10, with these places:
      | name       | kind  | at | north | off | elsewhere |
      | Gate well  | water | 2  | 200   |     |           |
      | The mill   | sight | 6  | -900  | 5   |           |
      | The baths  | sight | 30 | 0     |     | yes       |
      | Mill camp  | camp  | 9  | 40    |     |           |
    And this is planned for day 1:
      | kind   | "RIDE"                                                                         |
      | route  | {"fileId": "mill.gpx"}                                                         |
      | sights | [{"name": "The mill"}, {"name": "The baths"}, {"name": "A song of the hills"}] |

  Rule: Places and sights are where the file has them

    Scenario: Along the way, and where one turns off for one
      Then these places are along the way of day 1:
        | name      | kind  | km | off  |
        | Gate well | WATER | 2  | 200  |
        | The mill  | SIGHT | 5  | 1345 |
        | Mill camp | CAMP  | 9  | 40   |
      And the sights of day 1 are at:
        | name                | longitude | along | off  |
        | The mill            | 20.055    | 5000  | 1345 |
        | The baths           | 20.274    |       |      |
        | A song of the hills |           |       |      |

    Scenario: A way there and back: the order of the file says when a place is passed
      Given the file "back.gpx" goes from km 0 to 10 and back, with these places:
        | name      | kind  | at | north |
        | Gate well | water | 2  | 0     |
        | The top   | view  | 10 | 0     |
        | The inn   | food  | 4  | 50    |
        | Gate well | water | 2  | 0     |
      When the owner saves day 2:
        | kind  | "RIDE"                 |
        | route | {"fileId": "back.gpx"} |
      Then these places are along the way of day 2:
        | name      | kind  | km | off |
        | Gate well | WATER | 2  | 0   |
        | The top   | VIEW  | 10 | 0   |
        | The inn   | FOOD  | 16 | 50  |
        | Gate well | WATER | 18 | 0   |

    Scenario: The file of another program, with the kinds it has
      Given the file "other.gpx" of another program goes from km 0 to 10, with these places:
        | name      | kind           | at | north |
        | Gate well | Drinking Water | 2  | 200   |
        | Mill camp | Campground     | 9  | 0     |
      When the owner saves day 2:
        | kind  | "RIDE"                  |
        | route | {"fileId": "other.gpx"} |
      Then these places are along the way of day 2:
        | name      | kind  | km | off |
        | Gate well | WATER | 2  | 200 |
        | Mill camp | CAMP  | 9  | 0   |

    Scenario: The rest of the day is changed
      When the owner saves day 1:
        | kind   | "RIDE"                                                           |
        | title  | "To the mill"                                                    |
        | route  | {"facts": [{"name": "Gravel", "value": "A little"}]}             |
        | sights | [{"name": "the Mill", "latitude": 9.991906, "longitude": 20.054793, "alongMeters": 1}] |
      Then these places are along the way of day 1:
        | name      | kind  | km | off  |
        | Gate well | WATER | 2  | 200  |
        | The mill  | SIGHT | 5  | 1345 |
        | Mill camp | CAMP  | 9  | 40   |
      And the sights of day 1 are at:
        | name     | longitude | along | off  |
        | the Mill | 20.055    | 5000  | 1345 |

    Scenario: What is kept is what the files have
      Then of the ways of all plans 1 is as in its file, 0 are not
      When someone puts another file in the place of "mill.gpx", from km 0 to 9
      Then of the ways of all plans 0 are as in their files, 1 is not

  Rule: Nobody else says where they are

    Scenario Outline: Another way, other places
      When the owner saves day 1:
        | kind   | "RIDE"   |
        | route  | <route>  |
        | sights | <sights> |
      Then it is refused at:
        | where   | code   |
        | <where> | <code> |

      Examples:
        | route                                                                                                       | sights                                                  | where                 | code        |
        | {"points": [{"alongMeters": 2000, "kind": "WATER", "name": "Gate well", "latitude": 10, "longitude": 20}]}  | []                                                      | day.route.points      | FROM_FILE   |
        | {"line": "_p~iF~ps\|U", "alongMeters": [0], "heights": [1], "distanceMeters": 5, "climbMeters": 1}          | []                                                      | day.route.line        | FROM_FILE   |
        | {}                                                                                                          | [{"name": "The mill", "latitude": 10, "longitude": 20}] | day.sights.0.latitude | FROM_FILE   |
        | {}                                                                                                          | [{"name": "A tower", "latitude": 10, "longitude": 20}]  | day.sights.0.latitude | NOT_IN_FILE |

    Scenario: A new file without the place of a sight
      Given the file "short.gpx" goes from km 0 to 4, with these places:
        | name      | kind  | at | north |
        | The baths | sight | 3  | 0     |
      When the owner saves day 1:
        | kind   | "RIDE"                                         |
        | route  | {"fileId": "short.gpx"}                        |
        | sights | [{"name": "The mill"}, {"name": "The baths"}] |
      Then it is refused at:
        | where                 | code        |
        | day.sights.0.latitude | NOT_IN_FILE |
      When the owner draws day 1 from "short.gpx"
      Then it is refused at:
        | where           | code       |
        | sights.The mill | SIGHT_LOST |
      When the owner saves day 1:
        | kind   | "RIDE"                                                             |
        | route  | {"fileId": "short.gpx"}                                            |
        | sights | [{"name": "The mill", "hasNoPlace": true}, {"name": "The baths"}] |
      Then the sights of day 1 are at:
        | name      | longitude | along | off |
        | The mill  |           |       |     |
        | The baths | 20.027    | 3000  | 0   |

  Rule: Places are changed in the file: the way gets a new one

    Scenario: One more, one that changed, one less
      When the owner changes the places of day 1:
        | add    | [{"name": "The inn", "kind": "FOOD", "latitude": 10, "longitude": 20.0365}]                                |
        | change | [{"name": "Gate well", "newName": "Old well", "note": "Dry in summer"}, {"name": "The mill", "kind": "VIEW"}] |
        | remove | [{"name": "Mill camp"}]                                                                                    |
      Then these places are along the way of day 1:
        | name     | kind  | km | off  |
        | Old well | WATER | 2  | 200  |
        | The inn  | FOOD  | 4  | 0    |
        | The mill | VIEW  | 5  | 1345 |
      And the file of day 1 is another one than "mill.gpx"
      And of the ways of all plans 1 is as in its file, 0 are not

    Scenario: A sight keeps its place when that gets another name, and no place is taken from under it
      When the owner changes the places of day 1:
        | change | [{"name": "The mill", "newName": "The old mill"}] |
      Then the sights of day 1 are at:
        | name                | longitude | along | off  |
        | The old mill        | 20.055    | 5000  | 1345 |
        | The baths           | 20.274    |       |      |
        | A song of the hills |           |       |      |
      When the owner changes the places of day 1:
        | remove | [{"name": "The old mill"}] |
      Then it is refused at:
        | where               | code       |
        | sights.The old mill | SIGHT_LOST |

    Scenario: One of two with the same name, and one that is moved
      Given the file "back.gpx" goes from km 0 to 10 and back, with these places:
        | name      | kind  | at | north |
        | Gate well | water | 2  | 0     |
        | The top   | view  | 10 | 0     |
        | Gate well | water | 2  | 0     |
      And this is planned for day 2:
        | kind      | "RIDE"                                                         |
        | otherWays | [{"name": "Twice", "route": {"fileId": "back.gpx"}}] |
      When the owner changes the places of day 2, other way 0:
        | remove | [{"name": "Gate well"}] |
      Then it is refused at:
        | where                | code    |
        | remove.0.alongMeters | MISSING |
      When the owner changes the places of day 2, other way 0:
        | remove | [{"name": "Gate well", "alongMeters": 17000}]                                                                  |
        | change | [{"name": "The top", "latitude": 10, "longitude": 20.0091315}]                                                 |
        | add    | [{"name": "The inn", "kind": "FOOD", "latitude": 10, "longitude": 20.0730521, "alongMeters": 15000}] |
      Then these places are along the way of day 2, other way 0:
        | name      | kind  | km | off |
        | The top   | VIEW  | 1  | 0   |
        | Gate well | WATER | 2  | 0   |
        | The inn   | FOOD  | 8  | 0   |

    Scenario: What can't be
      When the owner changes the places of day 1:
        | change | [{"name": "No such place"}, {"name": "Gate well", "url": "nowhere"}] |
        | add    | [{"name": "The inn", "kind": "PALACE"}]                              |
      Then it is refused at:
        | where           | code      |
        | change.0.name   | NOT_FOUND |
        | change.1.url    | INVALID   |
        | add.0.kind      | INVALID   |
        | add.0.latitude  | MISSING   |
        | add.0.longitude | MISSING   |
      When the owner changes the places of day 1, read at version 0:
        | remove | [{"name": "Gate well"}] |
      Then it is refused at:
        | where   | code    |
        | version | CHANGED |
      When the owner changes the places of day 1, other way 0:
        | remove | [{"name": "Gate well"}] |
      Then it is refused at:
        | where      | code      |
        | ofOtherWay | NOT_FOUND |
      When the owner changes the places of day 2:
        | remove | [{"name": "Gate well"}] |
      Then it is refused at:
        | where | code    |
        |       | NO_FILE |

  Rule: For Garmin each place is on the track, and its name says where it is

    Scenario: The owner asks for it
      Then the file of day 1 for Garmin has the places:
        | L,Water,200m,Gate well |
        | R,The mill,1.3km       |
        | L,Camp,40m,Mill camp   |
      And there is no file for Garmin of "other.gpx"

    Scenario: So do guests
      When the owner shares the trip
      Then guests get the file of day 1 for Garmin with "L,Water,200m,Gate well"
