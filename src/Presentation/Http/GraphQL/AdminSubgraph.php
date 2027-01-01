<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AnswerActivity\AnswerActivity;
use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Application\CaptionPhoto\CaptionPhoto;
use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Application\ChangeDay\ChangeDay;
use App\Application\ChangeDay\Data\DayChange;
use App\Application\ChangeTrail\ChangeTrail;
use App\Application\ChangeTrail\Data\TrailChange;
use App\Application\ChangeTrip\ChangeTrip;
use App\Application\ChangeTrip\Data\TripChange;
use App\Application\ChooseMainPhoto\ChooseMainPhoto;
use App\Application\ChooseMainPhoto\Data\MainPhoto;
use App\Application\ChooseOutingMainPhoto\ChooseOutingMainPhoto;
use App\Application\ChooseOutingMainPhoto\Data\OutingMainPhoto;
use App\Application\ChooseOutingPhotos\ChooseOutingPhotos;
use App\Application\ChooseOutingPhotos\Data\OutingPhotos;
use App\Application\ChoosePhotos\ChoosePhotos;
use App\Application\ChoosePhotos\Data\PhotosToShow;
use App\Application\CreateTrail\CreateTrail;
use App\Application\CreateTrail\Data\TrailToCreate;
use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Application\DrawTrail\Data\TrailToDraw;
use App\Application\DrawTrail\DrawTrail;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Application\LeaveOutActivity\LeaveOutActivity;
use App\Application\NoteOuting\Data\OutingNote;
use App\Application\NoteOuting\NoteOuting;
use App\Application\RemoveTrail\Data\TrailToRemove;
use App\Application\RemoveTrail\RemoveTrail;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Application\RemoveTrip\RemoveTrip;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShareTrip\ShareTrip;
use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ShowAdventures;
use App\Application\ShowOnSite\Data\AdventureToShow;
use App\Application\ShowOnSite\Data\NamedSource;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ShowTrail;
use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrip;
use App\Application\ShowTrips\ShowTrips;
use App\Application\StopSharing\Data\TripToHide;
use App\Application\StopSharing\StopSharing;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Application\SuggestSlug\SuggestSlug;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Application\TakeOffSite\TakeOffSite;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\Photos;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Site;
use App\Domain\SitePage;
use App\Domain\Trail;
use App\Domain\TrailKind;
use App\Domain\TrailSource;
use App\Domain\Trip;
use GraphQL\Deferred;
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
    /** @var ReadTogether<string> */
    private readonly ReadTogether $thumbnails;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly TripFields $fields,
        private readonly PlanResolvers $plans,
        private readonly Site $site,
        Photos $photos,
    ) {
        $this->thumbnails = new ReadTogether(static fn (array $ids): array
            => $photos->thumbnails(array_map(HubId::fromTrusted(...), $ids)));
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                ...$this->plans->all(),
                'Query.trips' => fn (): array => $this->trips(),
                'Query.trip' => fn (mixed $root, array $args): ?array => $this->trip(self::text($args, 'id')),
                // only an app that asks for the pictures themselves waits for them
                'TripCover.thumbnail' => $this->thumbnail(...),
                'TripPhoto.thumbnail' => $this->thumbnail(...),
                'Mutation.createTrip' => fn (mixed $root, array $args): array => $this->create(self::input($args)),
                'Mutation.changeTrip' => fn (mixed $root, array $args): array => $this->change(self::input($args)),
                'Mutation.changeTripDay' => fn (mixed $root, array $args): array
                    => $this->changeDay(self::input($args)),
                'Mutation.chooseTripPhotos' => fn (mixed $root, array $args): array
                    => $this->choosePhotos(self::input($args)),
                'Mutation.chooseMainPhoto' => fn (mixed $root, array $args): array
                    => $this->chooseMainPhoto(self::input($args)),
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
                'Query.adventures' => fn (): array => $this->adventures(),
                'Query.trail' => fn (mixed $root, array $args): ?array => $this->trail(self::text($args, 'id')),
                'Mutation.createTrail' => fn (mixed $root, array $args): array
                    => $this->createTrail(self::input($args)),
                'Mutation.changeTrail' => fn (mixed $root, array $args): array
                    => $this->changeTrail(self::input($args)),
                'Mutation.drawTrail' => fn (mixed $root, array $args): array => $this->drawTrail(self::input($args)),
                'Mutation.answerTrailActivity' => fn (mixed $root, array $args): array
                    => $this->answerActivity(self::input($args)),
                'Mutation.noteTrailOuting' => fn (mixed $root, array $args): array
                    => $this->noteOuting(self::input($args)),
                'Mutation.chooseTrailPhotos' => fn (mixed $root, array $args): array
                    => $this->chooseOutingPhotos(self::input($args)),
                'Mutation.chooseOutingMainPhoto' => fn (mixed $root, array $args): array
                    => $this->chooseOutingMainPhoto(self::input($args)),
                'Mutation.removeTrail' => fn (mixed $root, array $args): array
                    => $this->removeTrail(self::text($args, 'id')),
                'Mutation.showOnSite' => fn (mixed $root, array $args): array => $this->showOnSite(self::input($args)),
                'Mutation.takeOffSite' => fn (mixed $root, array $args): array
                    => $this->takeOffSite(self::text($args, 'id')),
            ],
        );
    }

    /** @param mixed $photo as `TripFields::pictures()` gives it */
    private function thumbnail(mixed $photo): ?Deferred
    {
        return is_array($photo) && is_string($photo['id']) && $photo['thumbnailPath'] !== null
            ? $this->thumbnails->of($photo['id'], static fn (?string $thumbnail): ?string => $thumbnail)
            : null;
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
            default => $this->tripWithSite($shown),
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
            self::texts($input, 'ideaIds'),
            ($input['areDatesSettled'] ?? true) === true,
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
        return $this->changed($this->pipelines->run(ChoosePhotos::class, new PhotosToShow(
            self::text($input, 'tripId'),
            self::text($input, 'day'),
            self::texts($input, 'photoIds'),
        )), 'tripId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function chooseMainPhoto(array $input): array
    {
        return $this->changed($this->pipelines->run(ChooseMainPhoto::class, new MainPhoto(
            self::text($input, 'tripId'),
            self::text($input, 'day'),
            self::textOrNull($input, 'photoId'),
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
            default => ['trip' => $this->tripWithSite($shown), 'userErrors' => []],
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
    private function changed(Trip|InvalidValue|PlanMistakes|NoSuchTrip|BrokenPipe $result, string $id): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof NoSuchTrip => [
                'trip' => null,
                'userErrors' => [self::noSuchTrip(['input', $id])],
            ],
            $result instanceof InvalidValue => ['trip' => null, 'userErrors' => [self::invalid($result)]],
            $result instanceof PlanMistakes => [
                'trip' => null,
                'userErrors' => PlanResolvers::mistakes($result, ['input']),
            ],
            // called by GraphQL only when it is asked for
            default => ['trip' => fn (): ?array => $this->trip($result->id->asString()), 'userErrors' => []],
        };
    }

    /** @return list<array<string, mixed>> */
    private function adventures(): array
    {
        $listed = $this->pipelines->run(ShowAdventures::class, new AdventuresQuery());

        return $listed instanceof BrokenPipe
            ? throw self::failure($listed)
            : array_map(TrailFields::adventure(...), $listed->adventures);
    }

    /** @return ?array<string, mixed> */
    private function trail(string $id): ?array
    {
        $shown = $this->pipelines->run(ShowTrail::class, new TrailQuery($id));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchTrail => null,
            default => [
                ...TrailFields::trail($shown),
                ...$this->siteOf($shown),
                'siteSource' => self::source($shown->siteSource),
            ],
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function createTrail(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(CreateTrail::class, new TrailToCreate(
            self::text($input, 'name'),
            TrailKind::from(self::text($input, 'kind')),
            self::text($input, 'timeZone'),
            self::text($input, 'fileId'),
        )), 'id');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function changeTrail(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(ChangeTrail::class, new TrailChange(
            self::text($input, 'id'),
            self::textOrNull($input, 'name'),
            self::textOrNull($input, 'text'),
            is_int($input['officialMeters'] ?? null) ? $input['officialMeters'] : null,
            self::textOrNull($input, 'coverPhotoId'),
        )), 'id');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function drawTrail(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(DrawTrail::class, new TrailToDraw(
            self::text($input, 'trailId'),
            self::text($input, 'fileId'),
        )), 'trailId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function answerActivity(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(AnswerActivity::class, new AnswerToKeep(
            self::text($input, 'trailId'),
            self::text($input, 'activityId'),
            ($input['isPart'] ?? null) === true,
        )), 'trailId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function noteOuting(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(NoteOuting::class, new OutingNote(
            self::text($input, 'trailId'),
            self::text($input, 'activityId'),
            self::text($input, 'note'),
        )), 'trailId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function chooseOutingPhotos(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(ChooseOutingPhotos::class, new OutingPhotos(
            self::text($input, 'trailId'),
            self::text($input, 'activityId'),
            self::texts($input, 'photoIds'),
        )), 'trailId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function chooseOutingMainPhoto(array $input): array
    {
        return $this->changedTrail($this->pipelines->run(ChooseOutingMainPhoto::class, new OutingMainPhoto(
            self::text($input, 'trailId'),
            self::text($input, 'activityId'),
            self::textOrNull($input, 'photoId'),
        )), 'trailId');
    }

    /** @return array<string, mixed> */
    private function removeTrail(string $id): array
    {
        $removed = $this->pipelines->run(RemoveTrail::class, new TrailToRemove($id));

        return match (true) {
            $removed instanceof BrokenPipe => throw self::failure($removed),
            $removed instanceof NoSuchTrail => ['removedId' => null, 'userErrors' => [self::noSuchTrail(['id'])]],
            default => ['removedId' => $removed->id->asString(), 'userErrors' => []],
        };
    }

    /**
     * The trail after a change, or why there was none.
     *
     * @param string $id where the trail's id stands in the input
     * @return array<string, mixed>
     */
    private function changedTrail(Trail|InvalidValue|NoSuchTrail|BrokenPipe $result, string $id): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof NoSuchTrail => [
                'trail' => null,
                'userErrors' => [self::noSuchTrail(['input', $id])],
            ],
            $result instanceof InvalidValue => ['trail' => null, 'userErrors' => [self::invalid($result)]],
            // called by GraphQL only when it is asked for
            default => ['trail' => fn (): ?array => $this->trail($result->id->asString()), 'userErrors' => []],
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function showOnSite(array $input): array
    {
        $source = $input['source'] ?? null;
        $shown = $this->pipelines->run(ShowOnSite::class, new AdventureToShow(
            self::text($input, 'id'),
            self::textOrNull($input, 'slug'),
            ($input['withNotes'] ?? true) === true,
            is_array($source) ? new NamedSource(self::text($source, 'name'), self::text($source, 'url')) : null,
            is_array($input['photos'] ?? null) ? self::texts($input, 'photos') : null,
        ));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchAdventure => self::offSite([self::noSuchAdventure(['input', 'id'])]),
            $shown instanceof InvalidValue => self::offSite([self::invalid($shown)]),
            default => [
                'site' => $this->page($shown->page),
                'isPending' => $shown->isPending,
                'userErrors' => [],
            ],
        };
    }

    /** @return array<string, mixed> */
    private function takeOffSite(string $id): array
    {
        $taken = $this->pipelines->run(TakeOffSite::class, new AdventureToHide($id));

        return match (true) {
            $taken instanceof BrokenPipe => throw self::failure($taken),
            $taken instanceof NoSuchAdventure => self::offSite([self::noSuchAdventure(['id'])]),
            default => self::offSite([]),
        };
    }

    /**
     * @param list<array<string, mixed>> $errors
     * @return array<string, mixed>
     */
    private static function offSite(array $errors): array
    {
        return ['site' => null, 'isPending' => false, 'userErrors' => $errors];
    }

    /** @return array<string, mixed> */
    private function tripWithSite(ShownTrip $shown): array
    {
        return [...$this->fields->trip($shown), ...$this->siteOf($shown)];
    }

    /** @return array<string, mixed> */
    private function siteOf(ShownTrip|ShownTrail $shown): array
    {
        return [
            'site' => $shown->site === null ? null : $this->page($shown->site),
            // called by GraphQL only when it is asked for
            'siteSlug' => function () use ($shown): string {
                $slug = $this->pipelines->run(SuggestSlug::class, new SlugQuery($shown));

                return $slug instanceof BrokenPipe ? throw self::failure($slug) : $slug->asString();
            },
        ];
    }

    /** @return array<string, mixed> */
    private function page(SitePage $page): array
    {
        return [
            'url' => $this->site->pageAt($page->slug),
            'slug' => $page->slug->asString(),
            'withNotes' => $page->withNotes,
            'publishedAt' => TripFields::time($page->publishedAt),
            'source' => self::source($page->source),
        ];
    }

    /** @return ?array<string, mixed> */
    private static function source(?TrailSource $source): ?array
    {
        return $source === null ? null : ['name' => $source->name->asString(), 'url' => $source->url()];
    }

    /** @return array<string, mixed> */
    private static function invalid(InvalidValue $why): array
    {
        return ['path' => ['input', $why->field], 'code' => $why->code, 'message' => $why->message];
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function noSuchTrail(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'There is no such trail.'];
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function noSuchTrip(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'There is no such trip.'];
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function noSuchAdventure(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'There is no such trip or trail.'];
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The trips and trails could not be read or changed', 0, $why->exception);
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    private static function input(array $args): array
    {
        return is_array($args['input'] ?? null) ? $args['input'] : [];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return list<string>
     */
    private static function texts(array $args, string $name): array
    {
        return array_values(array_filter(is_array($args[$name] ?? null) ? $args[$name] : [], is_string(...)));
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
