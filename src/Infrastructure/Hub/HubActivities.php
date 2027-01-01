<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\Sky;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\TrackPoint;
use App\Domain\Weather;
use App\Infrastructure\Json;
use RuntimeException;

/** The activities from the platform's service `activities`, the towns and summits they reached from `explore`. */
final readonly class HubActivities implements Activities
{
    /** For a recording the service reads a whole file, half a second each. */
    private const int FILES_AT_ONCE = 4;
    private const string ACTIVITIES = 'query ($from: DateTime, $to: DateTime, $after: String) {'
        . ' activities(first: 100, after: $after, from: $from, to: $to) { nodes {'
        . ' id sport name startedAt durationSeconds distanceMeters elevationGainMeters route'
        . ' weather { temperatureCelsius lowestCelsius highestCelsius feelsLikeCelsius sky daylight'
        . ' wind { metersPerSecond gustsMetersPerSecond directionDegrees } }'
        . ' } pageInfo { hasNextPage endCursor } } }';
    private const string ALL = '{ activityOverview {'
        . ' id sport name startedAt endedAt durationSeconds distanceMeters elevationGainMeters route isOffSite } }';
    private const string PLACES = 'query ($ids: [ID!]!) { placesReached(ids: $ids) { activities {'
        . ' id towns { isFirst town { id name country } }'
        . ' summits { isFirst summit { id name kind elevationMeters latitude longitude } } } } }';
    private const string TRACK = 'query ($id: ID!) { activity(id: $id) { filePath'
        . ' track(maxPoints: 1000) { points { time latitude longitude elevationMeters } } } }';

    public function __construct(private Subgraph $activities, private Subgraph $explore)
    {
    }

    public function in(Span $span): array
    {
        try {
            $found = [];
            $after = null;
            do {
                $page = $this->activities->ask(self::ACTIVITIES, [
                    'from' => WireTime::write($span->from),
                    'to' => WireTime::write($span->to),
                    'after' => $after,
                ])->in('activities');
                $found = [...$found, ...$page->list('nodes')];
                $more = $page->in('pageInfo');
                $after = $more->isTrue('hasNextPage') ? $more->text('endCursor') : null;
            } while ($after !== null);
            $places = $this->places(array_map(static fn (Json $activity): string => $activity->text('id'), $found));

            // the service gives the newest first
            return array_reverse(array_map(
                static fn (Json $activity): Activity
                    => self::activity($activity, $places[$activity->text('id')] ?? null),
                $found,
            ));
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    public function all(): array
    {
        try {
            // the service gives the newest first
            return array_reverse(array_map(
                static fn (Json $activity): Activity => self::activity($activity, null),
                $this->activities->ask(self::ALL)->list('activityOverview'),
            ));
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    public function withPlaces(array $activities): array
    {
        try {
            $places = $this->places(array_map(
                static fn (Activity $activity): string => $activity->id->asString(),
                $activities,
            ));

            return array_map(static fn (Activity $activity): Activity => $activity->reaching(
                array_map(self::town(...), ($places[$activity->id->asString()] ?? null)?->list('towns') ?? []),
                array_map(self::summit(...), ($places[$activity->id->asString()] ?? null)?->list('summits') ?? []),
            ), $activities);
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    public function recordings(array $ids): array
    {
        $answers = $this->activities->askEach(array_map(
            static fn (HubId $id): array => [self::TRACK, ['id' => $id->asString()]],
            $ids,
        ), self::FILES_AT_ONCE);
        $recordings = [];
        foreach ($ids as $number => $id) {
            try {
                $recordings[$id->asString()] = self::recording($answers[$number]);
            } catch (RuntimeException) {
                // it is read another time
            }
        }

        return $recordings;
    }

    /**
     * @param list<string> $ids
     * @return array<string, Json> their `towns` and `summits` by activity; one that was not looked up yet is not in it
     */
    private function places(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $places = [];
        $answer = $this->explore->ask(self::PLACES, ['ids' => $ids])->in('placesReached');
        foreach ($answer->list('activities') as $activity) {
            $places[$activity->text('id')] = $activity;
        }

        return $places;
    }

    private static function unavailable(RuntimeException $exception): SourceUnavailable
    {
        return new SourceUnavailable('The service activities or explore did not answer as expected.', $exception);
    }

    private static function recording(Json|RuntimeException $answer): Recording
    {
        if ($answer instanceof RuntimeException) {
            throw $answer;
        }
        // one that is gone by now has none to read either
        $activity = $answer->in('activity');
        // no track is two things: one written in by hand has no file, and the file of another can't be read now
        if (!$activity->has('track') && $activity->has('filePath')) {
            throw new RuntimeException('The file of the activity could not be read');
        }

        return Recording::of($activity->has('track')
            ? array_map(self::point(...), $activity->in('track')->list('points'))
            : []);
    }

    /** @param ?Json $places null: not looked up yet */
    private static function activity(Json $activity, ?Json $places): Activity
    {
        return new Activity(
            HubId::fromTrusted($activity->text('id')),
            $activity->text('sport'),
            $activity->text('name'),
            WireTime::read($activity->text('startedAt')),
            (int) $activity->number('durationSeconds'),
            $activity->number('distanceMeters'),
            $activity->has('elevationGainMeters') ? $activity->number('elevationGainMeters') : null,
            // no route: its file was not read yet, or it has no positions
            $activity->has('route') ? $activity->texts('route') : [],
            $activity->has('weather') ? self::weather($activity->in('weather')) : null,
            array_map(self::town(...), $places?->list('towns') ?? []),
            array_map(self::summit(...), $places?->list('summits') ?? []),
            $activity->has('endedAt') ? WireTime::read($activity->text('endedAt')) : null,
            $activity->isTrue('isOffSite'),
        );
    }

    private static function town(Json $reached): TownReached
    {
        $town = $reached->in('town');

        return new TownReached(
            $town->text('id'),
            $town->text('name'),
            $town->text('country'),
            $reached->isTrue('isFirst'),
        );
    }

    private static function weather(Json $weather): Weather
    {
        $wind = $weather->in('wind');

        return new Weather(
            $weather->number('temperatureCelsius'),
            $weather->number('lowestCelsius'),
            $weather->number('highestCelsius'),
            $weather->number('feelsLikeCelsius'),
            // a kind of sky that is new there
            Sky::tryFrom($weather->text('sky')) ?? Sky::Unknown,
            $weather->isTrue('daylight'),
            $wind->number('metersPerSecond'),
            $wind->number('gustsMetersPerSecond'),
            (int) $wind->number('directionDegrees'),
        );
    }

    private static function summit(Json $reached): SummitReached
    {
        $summit = $reached->in('summit');

        return new SummitReached(
            $summit->text('id'),
            $summit->text('name'),
            $summit->text('kind') === 'PASS',
            $summit->has('elevationMeters') ? (int) $summit->number('elevationMeters') : null,
            Position::fromTrusted($summit->number('latitude'), $summit->number('longitude')),
            $reached->isTrue('isFirst'),
        );
    }

    private static function point(Json $point): TrackPoint
    {
        return new TrackPoint(
            WireTime::read($point->text('time')),
            $point->has('latitude') && $point->has('longitude')
                ? Position::fromTrusted($point->number('latitude'), $point->number('longitude'))
                : null,
            $point->has('elevationMeters') ? $point->number('elevationMeters') : null,
        );
    }
}
