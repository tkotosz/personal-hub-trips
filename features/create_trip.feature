Feature: A new trip

  A trip is a name and its days. Everything else is found by the hub, or added later.

  Rule: A trip has a name, two days and a time zone

    Scenario: A trip of three days
      When the owner makes the trip "Silver Coast" from 2026-05-01 to 2026-05-03 in "Europe/London"
      Then the trip has the days "2026-05-01, 2026-05-02, 2026-05-03"

    Scenario: A trip of one day
      When the owner makes the trip "Silver Coast" from 2026-05-01 to 2026-05-01 in "Europe/London"
      Then the trip has the days "2026-05-01"

    Scenario Outline: What is no trip
      When the owner makes the trip "<name>" from <from> to <to> in "<zone>"
      Then it is refused: "<field>" is <code>

      Examples:
        | name         | from       | to         | zone          | field    | code         |
        |              | 2026-05-01 | 2026-05-03 | Europe/London | name     | INVALID      |
        | Silver Coast | 2026-05-32 | 2026-05-03 | Europe/London | from     | INVALID      |
        | Silver Coast | 2026-05-01 | tomorrow   | Europe/London | to       | INVALID      |
        | Silver Coast | 2026-05-03 | 2026-05-01 | Europe/London | to       | BEFORE_START |
        | Silver Coast | 2026-05-01 | 2026-07-01 | Europe/London | to       | TOO_LONG     |
        | Silver Coast | 2026-05-01 | 2026-05-03 | Silverland    | timeZone | INVALID      |
