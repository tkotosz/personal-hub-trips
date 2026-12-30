<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CaptionPhoto\CaptionPhoto;
use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Application\ChangeDay\ChangeDay;
use App\Application\ChangeDay\Data\DayChange;
use App\Application\ChangeTrip\ChangeTrip;
use App\Application\ChangeTrip\Data\TripChange;
use App\Application\ChoosePhotos\ChoosePhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Application\LeaveOutActivity\LeaveOutActivity;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Application\RemoveTrip\RemoveTrip;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShareTrip\ShareTrip;
use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ShowTrip;
use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrip;
use App\Application\ShowTrips\ShowTrips;
use App\Application\StopSharing\Data\TripToHide;
use App\Application\StopSharing\StopSharing;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that needs one
 * resolved by running a use case. Expected problems of a mutation come back as `userErrors`; a store or a service
 * that is down (a `BrokenPipe`) is a GraphQL error.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly TripFields $fields)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.trips' => fn (): array => $this->trips(),
                'Query.trip' => fn (mixed $root, array $args): ?array => $this->trip(self::text($args, 'id')),
                'Mutation.createTrip' => fn (mixed $root, array $args): array => $this->create(self::input($args)),
                'Mutation.changeTrip' => fn (mixed $root, array $args): array => $this->change(self::input($args)),
                'Mutation.changeTripDay' => fn (mixed $root, array $args): array
                    => $this->changeDay(self::input($args)),
                'Mutation.chooseTripPhotos' => fn (mixed $root, array $args): array
                    => $this->choosePhotos(self::input($args)),
                'Mutation.captionTripPhoto' => fn (mixed $root, array $args): array
                    => $this->caption(self::input($args)),
                'Mutation.leaveOutTripActivity' => fn (mixed $root, array $args): array
                    => $this->leaveOut(self::input($args)),
                'Mutation.shareTrip' => fn (mixed $root, array $args): array
                    => $this->share(self::input($args)),
                'Mutation.stopSharingTrip' => fn (mixed $root, array $args): array
                    => $this->stopSharing(self::text($args, 'tripId')),
                'Mutation.removeTrip' => fn (mixed $root, array $args): array
                    => $this->remove(self::text($args, 'id')),
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    private function trips(): array
    {
        $listed = $this->pipelines->run(ShowTrips::class, new TripsQuery());

        return $listed instanceof BrokenPipe
            ? throw self::failure($listed)
            : array_map(static fn (ListedTrip $listed): array => [
                'id' => $listed->trip->id->asString(),
                'name' => $listed->trip->name->asString(),
                'from' => $listed->trip->period->first()->asString(),
                'to' => $listed->trip->period->last()->asString(),
                'cover' => $listed->cover === null ? null : TripFields::pictures($listed->cover),
                'isShared' => $listed->isShared,
            ], $listed->trips);
    }

    /** @return ?array<string, mixed> */
    private function trip(string $id): ?array
    {
        $shown = $this->pipelines->run(ShowTrip::class, new TripQuery($id));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchTrip => null,
            default => $this->fields->trip($shown),
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function create(array $input): array
    {
        return $this->changed($this->pipelines->run(CreateTrip::class, new TripToCreate(
            self::text($input, 'name'),
            self::text($input, 'from'),
            self::text($input, 'to'),
            self::text($input, 'timeZone'),
        )), 'id');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function change(array $input): array
    {
        return $this->changed($this->pipelines->run(ChangeTrip::class, new TripChange(
            self::text($input, 'id'),
            self::textOrNull($input, 'name'),
            self::textOrNull($input, 'from'),
            self::textOrNull($input, 'to'),
            self::textOrNull($input, 'timeZone'),
            self::textOrNull($input, 'text'),
            self::textOrNull($input, 'coverPhotoId'),
        )), 'id');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function changeDay(array $input): array
    {
        return $this->changed($this->pipelines->run(ChangeDay::class, new DayChange(
            self::text($input, 'tripId'),
            self::text($input, 'day'),
            self::textOrNull($input, 'title'),
            self::textOrNull($input, 'note'),
        )), 'tripId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function choosePhotos(array $input): array
    {
        $ids = is_array($input['photoIds'] ?? null) ? $input['photoIds'] : [];

        return $this->changed($this->pipelines->run(ChoosePhotos::class, new PhotosToShow(
            self::text($input, 'tripId'),
            self::text($input, 'day'),
            array_values(array_filter($ids, is_string(...))),
        )), 'tripId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function caption(array $input): array
    {
        return $this->changed($this->pipelines->run(CaptionPhoto::class, new CaptionToWrite(
            self::text($input, 'tripId'),
            self::text($input, 'photoId'),
            self::text($input, 'caption'),
        )), 'tripId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function leaveOut(array $input): array
    {
        return $this->changed($this->pipelines->run(LeaveOutActivity::class, new ActivityToLeaveOut(
            self::text($input, 'tripId'),
            self::text($input, 'activityId'),
            ($input['leftOut'] ?? true) === true,
        )), 'tripId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function share(array $input): array
    {
        $shown = $this->pipelines->run(ShareTrip::class, new TripToShare(
            self::text($input, 'tripId'),
            ($input['withPhotos'] ?? true) === true,
            ($input['withNotes'] ?? true) === true,
        ));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchTrip => ['trip' => null, 'userErrors' => [self::noSuchTrip(['input', 'tripId'])]],
            default => ['trip' => $this->fields->trip($shown), 'userErrors' => []],
        };
    }

    /** @return array<string, mixed> */
    private function stopSharing(string $id): array
    {
        $trip = $this->pipelines->run(StopSharing::class, new TripToHide($id));

        return $trip instanceof NoSuchTrip
            ? ['trip' => null, 'userErrors' => [self::noSuchTrip(['tripId'])]]
            : $this->changed($trip, 'tripId');
    }

    /** @return array<string, mixed> */
    private function remove(string $id): array
    {
        $removed = $this->pipelines->run(RemoveTrip::class, new TripToRemove($id));

        return match (true) {
            $removed instanceof BrokenPipe => throw self::failure($removed),
            $removed instanceof NoSuchTrip => ['removedId' => null, 'userErrors' => [self::noSuchTrip(['id'])]],
            default => ['removedId' => $removed->id->asString(), 'userErrors' => []],
        };
    }

    /**
     * The trip after a change, or why there was none.
     *
     * @param string $id where the trip's id stands in the input
     * @return array<string, mixed>
     */
    private function changed(Trip|InvalidValue|NoSuchTrip|BrokenPipe $result, string $id): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof NoSuchTrip => [
                'trip' => null,
                'userErrors' => [self::noSuchTrip(['input', $id])],
            ],
            $result instanceof InvalidValue => ['trip' => null, 'userErrors' => [[
                'path' => ['input', $result->field],
                'code' => $result->code,
                'message' => $result->message,
            ]]],
            // called by GraphQL only when it is asked for
            default => ['trip' => fn (): ?array => $this->trip($result->id->asString()), 'userErrors' => []],
        };
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function noSuchTrip(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'There is no such trip.'];
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The trips could not be read or changed', 0, $why->exception);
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
        return self::textOrNull($args, $name) ?? '';
    }

    /** @param array<array-key, mixed> $args */
    private static function textOrNull(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }
}
