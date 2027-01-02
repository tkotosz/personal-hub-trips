<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\GuestPlan;
use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\YearTrip;
use App\Domain\AdventureState;
use App\Domain\Day;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Tests\Support\InventedPlan;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

use function Safe\json_encode;

/** Every field guests get of a plan is listed here: one that is added has to be added here too, on purpose. */
final class GuestPlanTest extends TestCase
{
    private const array PLAN = [
        'state', 'distanceMeters', 'climbMeters', 'rideDayCount', 'summary', 'color', 'sleep', 'people',
        'areDatesSettled', 'trail', 'stages', 'todos', 'tickets', 'weather', 'files', 'days',
    ];
    private const array DAY = [
        'number', 'day', 'isPlanned', 'kind', 'title', 'brief', 'lead', 'label', 'timeZone', 'chosen', 'timesNote',
        'night', 'notes', 'warnings', 'links', 'backup', 'route', 'versions', 'drives', 'otherWays', 'sights',
    ];
    private const array ROUTE = [
        'distanceMeters', 'climbMeters', 'line', 'alongMeters', 'heights', 'unpaved', 'facts', 'towns', 'points',
        'fileName', 'file', 'garminFile',
    ];

    public function testTheFieldsGuestsGetAndNoOther(): void
    {
        $content = self::copy()->content;
        $day = self::first($content, 'days');

        self::assertEqualsCanonicalizing(self::PLAN, array_keys($content));
        self::assertEqualsCanonicalizing(
            ['what', 'note', 'due', 'dueText', 'isHard', 'phone', 'isDone'],
            array_keys(self::first($content, 'todos')),
        );
        self::assertEqualsCanonicalizing(['name', 'note', 'file'], array_keys(self::first($content, 'files')));
        self::assertEqualsCanonicalizing(self::DAY, array_keys($day));
        self::assertIsArray($day['route']);
        self::assertEqualsCanonicalizing(self::ROUTE, array_keys($day['route']));
        self::assertEqualsCanonicalizing(
            ['name', 'times', 'endsThere', 'title', 'timesNote', 'night', 'goesWith', 'route'],
            array_keys(self::first($day, 'versions')),
        );
        self::assertEqualsCanonicalizing(
            ['name', 'by', 'stops', 'minutes', 'distanceMeters'],
            array_keys(self::first($day, 'drives')),
        );
        self::assertEqualsCanonicalizing(
            ['name', 'when', 'minutes', 'route'],
            array_keys(self::first($day, 'otherWays')),
        );
        self::assertEqualsCanonicalizing(
            ['name', 'where', 'text', 'url', 'latitude', 'longitude', 'alongMeters', 'offMeters', 'credit'],
            array_keys(self::first($day, 'sights')),
        );
    }

    public function testWhatIsOnlyTheOwnersIsNotInIt(): void
    {
        $copy = self::copy();
        $content = json_encode($copy->content);

        // days off, what was left behind, what is open, the log, the list to pack, a to-do's and a file's id
        $own = ['Ask **early**', 'A second lamp', 'Which bridge', 'Another ferry', 'A lamp', 'ticket-1'];
        foreach ([...$own, InventedPlan::TODO] as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
        self::assertStringNotContainsString(self::share()->trip->asString(), $content);
    }

    public function testItsFilesAreKnownByAnotherNameAtEachAddress(): void
    {
        $copy = self::copy();
        $route = self::first($copy->content, 'days')['route'];
        self::assertIsArray($route);

        self::assertSame(['ticket-1', 'mill.gpx', 'garmin:mill.gpx'], array_values($copy->files));
        self::assertSame(['id' => array_search('garmin:mill.gpx', $copy->files, true)], $route['garminFile']);
        self::assertSame(['id' => array_search('mill.gpx', $copy->files, true)], $route['file']);
        self::assertSame([], array_intersect_key($copy->files, self::copy('BBBBBBBBBBBBBBBBBBBBBB')->files));
    }

    public function testAFileOfTheWholeTripThatIsNoGpxIsNotInIt(): void
    {
        $copy = self::copy(gpx: []);

        self::assertSame([], $copy->content['files']);
        self::assertSame(['mill.gpx', 'garmin:mill.gpx'], array_values($copy->files));
    }

    public function testThePicturesOfTheSightsAreApart(): void
    {
        $picture = InventedPlan::plan()->day(1)->fields['sights'][0]['picture'];

        self::assertSame(
            [
                ['number' => 1, 'sights' => [['name' => 'The mill', 'picture' => 'bytes of it']]],
                ['number' => 2, 'sights' => []],
            ],
            self::copy(pictures: [$picture ?? '' => 'bytes of it'])->sights,
        );
        self::assertSame(
            ['number' => 1, 'sights' => [['name' => 'The mill', 'picture' => null]]],
            self::copy()->sights[0],
        );
    }

    /**
     * @param array<array-key, mixed> $of
     * @return array<array-key, mixed> the first one of the list in it
     */
    private static function first(array $of, string $name): array
    {
        $list = $of[$name];
        self::assertIsArray($list);
        $first = $list[0];
        self::assertIsArray($first);

        return $first;
    }

    private static function share(string $address = 'AAAAAAAAAAAAAAAAAAAAAA'): Share
    {
        return new Share(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000001'),
            ShareAddress::fromTrusted($address),
            true,
            true,
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
        );
    }

    /**
     * @param list<string> $gpx
     * @param array<string, string> $pictures
     */
    private static function copy(
        string $address = 'AAAAAAAAAAAAAAAAAAAAAA',
        array $gpx = ['ticket-1'],
        array $pictures = [],
    ): GuestPlan {
        $plan = InventedPlan::plan();
        $trip = new Trip(
            self::share()->trip,
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted('2026-05-01'), Day::fromTrusted('2026-05-02')),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable('2026-04-01T12:00:00Z'),
        );

        return GuestPlan::of(
            new ShownPlan(new YearTrip(PlannedTrip::of($trip, $plan), AdventureState::Planned, null), $plan),
            self::share($address),
            $gpx,
            $pictures,
        );
    }
}
