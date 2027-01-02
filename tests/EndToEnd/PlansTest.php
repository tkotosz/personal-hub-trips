<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Plan\TripPlans;
use App\Domain\PublicPages;
use App\Domain\Trips;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\Postgres\PostgresPublicPages;
use App\Infrastructure\Postgres\PostgresTripPlans;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Presentation\Cli\Fill\StandardInput;
use App\Tests\Support\InventedPlan;
use App\Tests\Support\InventedRide;
use App\Tests\Support\PostgresSchema;
use App\Tests\Support\TestClock;
use App\Tests\Support\WholeSchema;
use App\Tests\TestContainer;
use PDO;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Console;
use Turnout\Kernel;
use Turnout\Testing\CommandLines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

use function Safe\file_put_contents;
use function Safe\json_encode;
use function Safe\preg_replace;
use function Safe\tempnam;
use function Safe\unlink;

/** A plan from where it is given to where it is read, through HTTP and the console, on PostgreSQL. */
final class PlansTest extends TestCase
{
    private static ?PostgresSchema $schema = null;
    private Kernel $kernel;
    private string $input;

    protected function setUp(): void
    {
        self::$schema = PostgresSchema::create();
        $this->input = tempnam(sys_get_temp_dir(), 'plan');
        $this->kernel = TestContainer::kernel([
            PDO::class => self::$schema->pdo,
            Trips::class => PostgresTrips::class,
            TripPlans::class => PostgresTripPlans::class,
            PublicPages::class => PostgresPublicPages::class,
            StandardInput::class => new StandardInput($this->input),
        ]);
        $container = $this->kernel->container();
        $container->get(TestClock::class)->set('2026-01-10T10:00:00Z');
        $container->get(InMemoryFiles::class)->files = [
            // without heights no way is drawn from it, so the day is given its own line and places
            'mill.gpx' => preg_replace('~<ele>.*?</ele>~', '', InventedRide::gpx(0.0, 10.0)),
        ];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
        unlink($this->input);
    }

    public function testEverythingThatIsGivenIsReadAgain(): void
    {
        $id = $this->trip();
        $errors = ' { userErrors { path code message } } }';

        self::assertSame(['changeTripPlan' => ['userErrors' => []]], $this->ask(
            'mutation ($input: ChangeTripPlanInput!) { changeTripPlan(input: $input)' . $errors,
            ['input' => ['tripId' => $id, ...InventedPlan::head()]],
        ));
        self::assertSame(['saveTripPlanDay' => ['userErrors' => []]], $this->ask(
            'mutation ($input: SaveTripPlanDayInput!) { saveTripPlanDay(input: $input)' . $errors,
            ['input' => ['tripId' => $id, 'number' => 1, 'version' => 0, 'day' => InventedPlan::day()]],
        ));

        // everything the schema has: a field without a value where one has to be is an error
        $plan = $this->ask('{ tripPlan(id: "' . $id . '") ' . WholeSchema::ofAdmin()->selection('TripPlan') . ' }');
        self::assertIsArray($plan['tripPlan']);
        self::assertIsArray($plan['tripPlan']['days']);
        self::assertEquals(self::expectedHead(), $plan['tripPlan']['head']);
        self::assertEquals(self::expectedDay(), $plan['tripPlan']['days'][0]);
        self::assertCount(2, $plan['tripPlan']['days']);
        $year = $this->ask('{ tripYear(year: 2026) ' . WholeSchema::ofAdmin()->selection('TripYear') . ' }');
        self::assertIsArray($year['tripYear']);
        self::assertEquals([$plan['tripPlan']['trip']], $year['tripYear']['trips']);
    }

    public function testVisitorsReadItsNameSentenceMonthAndLength(): void
    {
        $id = $this->trip();
        $query = '{ publicPlans { name summary month distanceMeters } }';
        self::assertSame(['publicPlans' => []], $this->visit($query));

        $this->ask('mutation { changeTripPlan(input: { tripId: "' . $id . '", isOnSite: true, summary: "To the mill",'
            . ' people: "Ada" }) { userErrors { code } } }');
        $this->ask('mutation { saveTripPlanDay(input: { tripId: "' . $id . '", number: 1, version: 0, day: {'
            . ' kind: RIDE, route: { distanceMeters: 84000, climbMeters: 9 } } }) { userErrors { code } } }');

        self::assertSame(['publicPlans' => [[
            'name' => 'Silver Coast',
            'summary' => 'To the mill',
            'month' => '2026-05',
            'distanceMeters' => 80000,
        ]]], $this->visit($query));
    }

    public function testAPlanFromTheConsole(): void
    {
        $document = [
            'trip' => ['name' => 'Silver Coast', 'from' => '2026-05-01', 'to' => '2026-05-02', 'timeZone' => 'UTC'],
            'plan' => InventedPlan::head(),
            'days' => [['number' => 1, ...InventedPlan::day()], ['number' => 2, 'kind' => 'SWIM']],
        ];
        [$code, $output, $errors] = $this->fill($document);
        self::assertSame([2, ''], [$code, $output]);
        self::assertStringContainsString('days.1.kind: This is one of RIDE, HIKE, TRAVEL, REST, WORK.', $errors);
        self::assertSame([], $this->trips());

        $document['days'][1]['kind'] = 'REST';
        [$code, $output] = $this->fill($document);
        self::assertSame(0, $code);
        $id = trim($output);
        self::assertSame([['id' => $id]], $this->trips());
        $plan = $this->ask('{ tripPlan(id: "' . $id . '") { days ' . WholeSchema::ofAdmin()->selection('PlanDay')
            . ' } }');
        self::assertIsArray($plan['tripPlan']);
        self::assertIsArray($plan['tripPlan']['days']);
        self::assertEquals(self::expectedDay(), $plan['tripPlan']['days'][0]);

        self::assertSame(2, $this->fill($document, "--trip=$id")[0], 'it is planned already');
        self::assertSame([0, "$id\n"], array_slice($this->fill($document, "--trip=$id", '--again'), 0, 2));
    }

    /** @return array<string, mixed> */
    private static function expectedHead(): array
    {
        return [
            ...array_diff_key(InventedPlan::head(), ['ideaIds' => true, 'trailId' => true]),
            'ideas' => [['id' => 'idea-1']],
            'trail' => null,
            'files' => [['name' => 'Ticket', 'note' => 'Printed', 'file' => ['id' => 'ticket-1']]],
        ];
    }

    /** @return array<string, mixed> */
    private static function expectedDay(): array
    {
        $day = InventedPlan::day();
        self::assertIsArray($day['route']);
        self::assertIsArray($day['otherWays']);
        self::assertIsArray($day['otherWays'][0]);
        self::assertIsArray($day['otherWays'][0]['route']);
        $day['route']['file'] = ['id' => $day['route']['fileId']];
        $day['otherWays'][0]['route']['file'] = null;
        unset($day['route']['fileId'], $day['otherWays'][0]['route']['fileId']);

        return ['number' => 1, 'day' => '2026-05-01', 'version' => 1, ...$day];
    }

    private function trip(): string
    {
        $made = $this->ask('mutation { createTrip(input: { name: "Silver Coast", from: "2026-05-01",'
            . ' to: "2026-05-02", timeZone: "Europe/London" }) { trip { id } } }');
        self::assertIsArray($made['createTrip']);
        self::assertIsArray($made['createTrip']['trip']);
        self::assertIsString($made['createTrip']['trip']['id']);

        return $made['createTrip']['trip']['id'];
    }

    private function trips(): mixed
    {
        return $this->ask('{ trips { id } }')['trips'];
    }

    /**
     * @param array<string, mixed> $document
     * @return array{int, string, string} the exit code, the output and the errors
     */
    private function fill(array $document, string ...$options): array
    {
        file_put_contents($this->input, json_encode($document));
        $console = Console::standalone($this->kernel, 'trips', 'test');
        $ran = CommandLines::run($console, ['plans:fill', ...array_values($options)]);

        return [$ran->code, $ran->output, $ran->errors];
    }

    /** @return array<array-key, mixed> */
    private function visit(string $query): array
    {
        return $this->data('/graphql/public', ['query' => $query]);
    }

    /**
     * @param array<string, mixed> $variables
     * @return array<array-key, mixed>
     */
    private function ask(string $query, array $variables = []): array
    {
        return $this->data('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array<array-key, mixed> there are no errors
     */
    private function data(string $path, array $request): array
    {
        $answer = Responses::json($this->kernel->handle(Requests::json($path, $request)));
        self::assertIsArray($answer);
        self::assertSame(['data'], array_keys($answer), json_encode($answer['errors'] ?? []));
        self::assertIsArray($answer['data']);

        return $answer['data'];
    }
}
