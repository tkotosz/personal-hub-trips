<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\EncodedLine;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\TripPlan;

/** An invented plan that says everything a plan can say, in the words of the schema's inputs. */
final readonly class InventedPlan
{
    public const string TODO = 'todo-1';

    /** @return array<string, mixed> as ChangeTripPlanInput */
    public static function head(): array
    {
        return [
            'summary' => 'From the gate to the mill',
            'color' => '#45c4e6',
            'sleep' => 'Tent',
            'people' => 'Ada and Ben',
            'areDatesSettled' => false,
            'daysOff' => [1],
            'areDaysOffApproved' => true,
            'daysOffNote' => 'Ask **early**',
            'workDays' => [2],
            'todos' => [[
                'id' => self::TODO,
                'what' => 'Book the ferry',
                'note' => '[Times](https://ferry.example/times)',
                'due' => '2026-03-01',
                'dueText' => 'After 1 March',
                'isHard' => true,
                'phone' => '+44 20 7946 0000',
                'isDone' => false,
            ]],
            'open' => [['what' => 'Which bridge', 'note' => 'The **old** one?']],
            'tickets' => [['what' => 'Ferry', 'note' => 'For two', 'state' => 'Booked']],
            'pack' => ['A lamp'],
            'weather' => [[
                'place' => 'Mill',
                'heightMeters' => 400,
                'dayAndNight' => '22 / 10 °C',
                'coldestNight' => '4 °C',
                'dryDays' => '20 of 31',
            ]],
            'log' => [['day' => '2026-02-01', 'text' => 'Another ferry'], ['day' => '2026-01-05', 'text' => 'Begun']],
            'ideaIds' => ['idea-1'],
            'trailId' => null,
            'stages' => [],
            'otherDates' => [['from' => '2026-05-15', 'to' => '2026-05-16', 'note' => 'When it rains']],
            'leftBehind' => ['A second lamp'],
            'files' => [['name' => 'Ticket', 'note' => 'Printed', 'fileId' => 'ticket-1']],
            'isOnSite' => true,
        ];
    }

    /** @return array<string, mixed> as PlanDayInput */
    public static function day(): array
    {
        $line = [
            'distanceMeters' => 1500.5,
            'climbMeters' => 20,
            'line' => EncodedLine::of([[10.0, 20.0], [10.01, 20.0]]),
        ];

        return [
            'kind' => 'RIDE',
            'title' => 'To the mill',
            'brief' => 'The ferry does not wait',
            'lead' => 'Along the **coast**',
            'label' => 'Stage 1',
            'timeZone' => 'Europe/Paris',
            'route' => [
                ...$line,
                'alongMeters' => [0, 1500],
                'heights' => [3, 23],
                'unpaved' => [['fromMeters' => 200, 'toMeters' => 900]],
                'facts' => [['name' => 'Gravel', 'value' => 'A little']],
                'towns' => [['alongMeters' => 700, 'name' => 'Silverton']],
                'points' => [[
                    'alongMeters' => 800,
                    'kind' => 'BAKERY',
                    'name' => 'The oven',
                    'latitude' => 10.5,
                    'longitude' => 20.5,
                    'offMeters' => 50,
                    'opening' => 'Mo-Fr 07:00-19:00',
                    'note' => 'Buns',
                    'url' => 'https://oven.example/',
                ]],
                'fileName' => 'mill.gpx',
                'fileId' => 'mill.gpx',
            ],
            'versions' => [[
                'name' => 'Early',
                'times' => [
                    self::time(['at' => 480, 'what' => 'Off', 'stay' => '1 h', 'note' => 'Slowly']),
                    self::time([
                        'at' => 600,
                        'kind' => 'FIXED',
                        'what' => 'Ferry',
                        'alongMeters' => 1000,
                        'beThereBy' => 590,
                        'wayMinutes' => 30,
                        'leaveFrom' => 0,
                        'readyAt' => 500,
                        'isRestOfRide' => true,
                        'arrivesAt' => 660,
                        'why' => 'Tickets',
                        'ifMissed' => 'The next one',
                        'phone' => '+44 20 7946 0001',
                        'source' => 'Last year',
                        'doubt' => 'Not on Sundays',
                    ]),
                    self::time(['at' => 1000, 'kind' => 'OPENS', 'what' => 'Bridge', 'opensAt' => 990]),
                ],
                'endsThere' => true,
                'title' => 'Early to the mill',
                'timesNote' => 'By the clocks there',
                'route' => null,
                'night' => null,
                'goesWith' => [['day' => 2, 'version' => 0]],
            ]],
            'chosen' => 0,
            'timesNote' => 'In minutes',
            'night' => [
                'name' => 'Mill meadow',
                'text' => 'By the **lake**',
                'url' => 'https://meadow.example/',
                'phone' => '+44 20 7946 0002',
                'season' => 'May to October',
                'isBooked' => true,
            ],
            'notes' => [['what' => 'Water', 'note' => 'At the gate']],
            'warnings' => [['what' => 'No water on the way', 'note' => 'Fill up **at the gate**']],
            'drives' => [[
                'name' => 'To the start',
                'by' => 'TRAIN',
                'stops' => [
                    ['name' => 'Silverton', 'what' => null, 'latitude' => 10.0, 'longitude' => 20.0],
                    ['name' => 'Mill yard', 'what' => 'Leave car A', 'latitude' => 10.5, 'longitude' => 20.5],
                ],
                'minutes' => 50,
                'distanceMeters' => 42_000.5,
                'line' => EncodedLine::of([[10.0, 20.0], [10.2, 20.4], [10.5, 20.5]]),
            ]],
            'links' => [['name' => 'The stage', 'url' => 'https://stage.example/1', 'note' => 'With a **map**']],
            'open' => ['Which bridge'],
            'otherWays' => [[
                'name' => 'Over the hill',
                'when' => 'When it is dry',
                'minutes' => 90,
                'route' => [
                    ...$line,
                    'alongMeters' => [0, 1400],
                    'heights' => [3, 23],
                    'unpaved' => [],
                    'facts' => [],
                    'towns' => [],
                    'points' => [],
                    'fileName' => null,
                    'fileId' => null,
                ],
            ]],
            'backup' => [
                'title' => 'No ferry',
                'text' => 'Around the bay',
                'steps' => [['what' => 'Back to the gate', 'note' => 'Lights on', 'length' => '4 km']],
                'legs' => [
                    self::leg(['minutes' => 20, 'rideMeters' => 4000, 'to' => 'Gate']),
                    self::leg([
                        'minutes' => 40,
                        'ferry' => 'The small one',
                        'everyMinutes' => 60,
                        'departures' => [700],
                    ]),
                ],
                'note' => 'It costs more',
                'tooLate' => 'Stay at the gate',
            ],
            'sights' => [[
                'name' => 'The mill',
                'where' => 'On the hill',
                'text' => 'It **turns**',
                'url' => 'https://mill.example/',
                'latitude' => 10.25,
                'longitude' => 20.25,
                'alongMeters' => 900,
                'offMeters' => 120,
                'credit' => '[Ada](https://ada.example/)',
                'picture' => InventedRide::picture('a mill'),
            ]],
        ];
    }

    /** As it is kept, with the day as its first one. The picture stands by its name. */
    public static function plan(): TripPlan
    {
        $day = self::day();
        $day['sights'] = [['name' => 'The mill', 'picture' => 'a-mill']];

        return new TripPlan(PlanHead::fromStore(self::head()), [1 => PlanDay::fromStore(1, 3, $day)]);
    }

    /**
     * @param array<string, mixed> $time
     * @return array<string, mixed>
     */
    private static function time(array $time): array
    {
        return [
            'at' => 0,
            'kind' => 'MOVING',
            'what' => '',
            'note' => null,
            'stay' => null,
            'alongMeters' => null,
            'beThereBy' => null,
            'wayMinutes' => null,
            'leaveFrom' => null,
            'readyAt' => null,
            'isRestOfRide' => false,
            'arrivesAt' => null,
            'why' => null,
            'ifMissed' => null,
            'phone' => null,
            'source' => null,
            'doubt' => null,
            'opensAt' => null,
            ...$time,
        ];
    }

    /**
     * @param array<string, mixed> $leg
     * @return array<string, mixed>
     */
    private static function leg(array $leg): array
    {
        return [
            'minutes' => 0,
            'rideMeters' => null,
            'to' => null,
            'ferry' => null,
            'everyMinutes' => null,
            'departures' => [],
            ...$leg,
        ];
    }
}
