<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AllowDaysOff\AllowDaysOff;
use App\Application\AllowDaysOff\Data\DaysToAllow;
use App\Application\ChangePlan\ChangePlan;
use App\Application\ChangePlan\Data\PlanChange;
use App\Application\ChangePlanPlaces\ChangePlanPlaces;
use App\Application\ChangePlanPlaces\Data\PlacesToChange;
use App\Application\ChoosePlanVersion\ChoosePlanVersion;
use App\Application\ChoosePlanVersion\Data\VersionToChoose;
use App\Application\DrawPlanDay\Data\DayToDraw;
use App\Application\DrawPlanDay\DrawPlanDay;
use App\Application\MakeGarminFile\Data\WayFile;
use App\Application\MakeGarminFile\MakeGarminFile;
use App\Application\SavePlanDay\Data\DayToSave;
use App\Application\SavePlanDay\SavePlanDay;
use App\Application\ShowPlan\Data\PlanQuery;
use App\Application\ShowPlan\ShowPlan;
use App\Application\ShowPlanPictures\Data\PicturesQuery;
use App\Application\ShowPlanPictures\ShowPlanPictures;
use App\Application\ShowYear\Data\YearQuery;
use App\Application\ShowYear\ShowYear;
use App\Application\TickTodo\Data\TodoToTick;
use App\Application\TickTodo\TickTodo;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\WayOfDay;
use App\Domain\Trip;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of `schema/admin.graphql` about what is planned. */
final readonly class PlanResolvers
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, callable(mixed, array<array-key, mixed>): mixed> */
    public function all(): array
    {
        return [
            'Query.tripYear' => fn (mixed $root, array $args): array => $this->year(self::number($args, 'year')),
            'Query.tripPlan' => fn (mixed $root, array $args): ?array => $this->plan(self::text($args, 'id')),
            'Query.tripPlanGarminFile' => fn (mixed $root, array $args): ?string
                => $this->garminFile(self::text($args, 'tripId'), self::text($args, 'fileId')),
            'Mutation.changeTripPlan' => fn (mixed $root, array $args): array => $this->change(self::input($args)),
            'Mutation.saveTripPlanDay' => fn (mixed $root, array $args): array => $this->saveDay(self::input($args)),
            'Mutation.drawTripPlanDay' => fn (mixed $root, array $args): array => $this->drawDay(self::input($args)),
            'Mutation.changeTripPlanPlaces' => fn (mixed $root, array $args): array
                => $this->changePlaces(self::input($args)),
            'Mutation.choosePlanVersion' => fn (mixed $root, array $args): array => $this->changed(
                $this->pipelines->run(ChoosePlanVersion::class, new VersionToChoose(
                    self::text($args, 'tripId'),
                    self::number($args, 'number'),
                    self::number($args, 'version'),
                )),
                [],
            ),
            'Mutation.tickTripTodo' => fn (mixed $root, array $args): array => $this->changed(
                $this->pipelines->run(TickTodo::class, new TodoToTick(
                    self::text($args, 'tripId'),
                    self::text($args, 'todoId'),
                    ($args['isDone'] ?? null) === true,
                )),
                [],
            ),
            'Mutation.setDaysOffAllowance' => fn (mixed $root, array $args): array
                => $this->allowDaysOff(self::number($args, 'year'), self::number($args, 'days')),
        ];
    }

    /**
     * @param list<string> $path where the plan stands in the arguments
     * @return list<array<string, mixed>>
     */
    public static function mistakes(PlanMistakes $mistakes, array $path): array
    {
        return array_map(static fn (PlanMistake $mistake): array => [
            'path' => [...$path, ...$mistake->path],
            'code' => $mistake->code,
            'message' => $mistake->message,
        ], $mistakes->all);
    }

    /** @return array<string, mixed> */
    private function year(int $year): array
    {
        $shown = $this->pipelines->run(ShowYear::class, new YearQuery($year));

        return $shown instanceof BrokenPipe ? throw self::failure($shown) : PlanFields::year($shown);
    }

    /** @return ?array<string, mixed> */
    private function plan(string $id): ?array
    {
        $shown = $this->pipelines->run(ShowPlan::class, new PlanQuery($id));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchTrip => null,
            default => PlanFields::plan($shown, function () use ($shown): array {
                $found = $this->pipelines->run(ShowPlanPictures::class, new PicturesQuery($shown->trip->trip->id));

                return $found instanceof BrokenPipe ? throw self::failure($found) : $found->byName;
            }),
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function change(array $input): array
    {
        return $this->changed($this->pipelines->run(ChangePlan::class, new PlanChange(
            self::text($input, 'tripId'),
            array_diff_key($input, ['tripId' => true]),
        )), ['input']);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function saveDay(array $input): array
    {
        return $this->changed($this->pipelines->run(SavePlanDay::class, new DayToSave(
            self::text($input, 'tripId'),
            self::number($input, 'number'),
            self::number($input, 'version'),
            is_array($input['day'] ?? null) ? $input['day'] : [],
        )), ['input']);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function drawDay(array $input): array
    {
        return $this->changed($this->pipelines->run(DrawPlanDay::class, new DayToDraw(
            self::text($input, 'tripId'),
            self::number($input, 'number'),
            is_int($input['version'] ?? null) ? $input['version'] : null,
            self::text($input, 'fileId'),
        )), ['input']);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function changePlaces(array $input): array
    {
        $keys = ['tripId', 'number', 'version', 'ofVersion', 'ofOtherWay'];

        return $this->changed($this->pipelines->run(ChangePlanPlaces::class, new PlacesToChange(
            self::text($input, 'tripId'),
            self::number($input, 'number'),
            self::number($input, 'version'),
            new WayOfDay(
                is_int($input['ofVersion'] ?? null) ? $input['ofVersion'] : null,
                is_int($input['ofOtherWay'] ?? null) ? $input['ofOtherWay'] : null,
            ),
            array_diff_key($input, array_flip($keys)),
        )), ['input']);
    }

    private function garminFile(string $trip, string $file): ?string
    {
        $made = $this->pipelines->run(MakeGarminFile::class, new WayFile($trip, $file));

        return match (true) {
            $made instanceof BrokenPipe => throw self::failure($made),
            $made instanceof NoSuchTrip => null,
            default => $made->gpx,
        };
    }

    /** @return array<string, mixed> */
    private function allowDaysOff(int $year, int $days): array
    {
        $allowed = $this->pipelines->run(AllowDaysOff::class, new DaysToAllow($year, $days));

        return match (true) {
            $allowed instanceof BrokenPipe => throw self::failure($allowed),
            $allowed instanceof PlanMistakes => ['year' => null, 'userErrors' => self::mistakes($allowed, [])],
            // called by GraphQL only when it is asked for
            default => ['year' => fn (): array => $this->year($allowed->year), 'userErrors' => []],
        };
    }

    /**
     * The plan after a change, or why there was none.
     *
     * @param list<string> $path where what was given stands in the arguments
     * @return array<string, mixed>
     */
    private function changed(Trip|PlanMistakes|NoSuchTrip|BrokenPipe $result, array $path): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof NoSuchTrip => ['plan' => null, 'userErrors' => [
                ['path' => [...$path, 'tripId'], 'code' => 'NOT_FOUND', 'message' => 'There is no such trip.'],
            ]],
            $result instanceof PlanMistakes => ['plan' => null, 'userErrors' => self::mistakes($result, $path)],
            // called by GraphQL only when it is asked for
            default => ['plan' => fn (): ?array => $this->plan($result->id->asString()), 'userErrors' => []],
        };
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('What is planned could not be read or changed', 0, $why->exception);
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    private static function input(array $args): array
    {
        return is_array($args['input'] ?? null) ? $args['input'] : [];
    }

    /** @param array<array-key, mixed> $args */
    private static function text(array $args, string $name): string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : '';
    }

    /** @param array<array-key, mixed> $args */
    private static function number(array $args, string $name): int
    {
        return is_int($args[$name] ?? null) ? $args[$name] : -1;
    }
}
