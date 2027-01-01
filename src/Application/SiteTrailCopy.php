<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\AlongTrail;
use App\Domain\Corridor;
use App\Domain\Day;
use App\Domain\EncodedLine;
use App\Domain\Passage;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\StageProgress;
use App\Domain\Trail;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use App\Domain\TrailStamp;
use App\Domain\Words;
use DateTimeImmutable;

/**
 * What visitors of the owner's site get of a trail. Every field is named here and in `SiteParts`, so nothing new
 * reaches them by itself. Never in it: ids of the hub, clock times, activities the owner was asked about or said no to,
 * photos they did not choose, and anything of an outing that, or whose day, was not over for 24 hours yet: how far the
 * trail is, is measured without it.
 */
final readonly class SiteTrailCopy
{
    /** For the drawing of its heights on a card. */
    private const int HEIGHTS = 240;

    /** Null when the page does not say who made the trail: visitors never see one without. */
    public static function of(
        Trail $trail,
        TrailLine $line,
        SitePage $page,
        SiteSource $source,
        DateTimeImmutable $now,
    ): ?PublicCopy {
        if ($page->source === null) {
            return null;
        }
        $outings = self::outings($trail, $line, $source, $now);
        $progress = TrailProgress::of(
            $line,
            array_map(static fn (ShownOuting $outing): Passage => $outing->passage, $outings),
        );
        $shown = new ShownTrail($trail, $line, $progress, $outings, [], [], null);
        $photos = array_merge(...array_map(self::photosOf(...), $outings));
        $cover = SiteParts::cover($trail->cover, $photos);
        $state = $progress->state();
        $first = $outings[0]->day ?? null;
        $last = $outings === [] ? null : $outings[count($outings) - 1]->day;
        $common = [
            'kind' => match ($trail->kind) {
                TrailKind::OnFoot => 'TRAIL_ON_FOOT',
                TrailKind::ByBike => 'TRAIL_BY_BIKE',
            },
            'state' => $state->value,
            'name' => $trail->name->asString(),
            'text' => $page->withNotes ? $trail->text->orNull() : null,
            'distanceMeters' => $line->meters(),
            'doneMeters' => $progress->doneMeters(),
        ];
        [$done, $ahead] = self::lines($progress);

        return new PublicCopy(
            [
                ...$common,
                'from' => $first?->asString(),
                'to' => $state === AdventureState::Finished ? $last?->asString() : null,
                'dayCount' => count(array_unique(array_map(
                    static fn (ShownOuting $outing): string => $outing->day->asString(),
                    $outings,
                ))),
                'elevationGainMeters' => array_sum(array_map(
                    static fn (ShownOuting $outing): float => $outing->activity->elevationGainMeters ?? 0.0,
                    $outings,
                )),
                'cover' => $cover === null ? null : SiteParts::picture($cover->photo, $page),
                'done' => $done,
                'ahead' => $ahead,
                'trail' => self::inShort($shown, $page),
            ],
            [
                ...$common,
                'source' => ['name' => $page->source->name->asString(), 'url' => $page->source->url()],
                'officialMeters' => $trail->officialMeters,
                'cover' => $cover === null ? null : SiteParts::photo($cover, $page),
                'stages' => array_map(self::stage(...), $progress->stages),
                'stamps' => array_map(static fn (int $number, TrailStamp $stamp): array => [
                    'name' => $stamp->name->asString(),
                    'latitude' => $stamp->position->latitude,
                    'longitude' => $stamp->position->longitude,
                    'stage' => $line->stageAt($stamp->point)->number,
                    'alongMeters' => $line->metersTo($stamp->point),
                    'passedOn' => $shown->stampedOn($number)?->asString(),
                ], array_keys($line->stamps), $line->stamps),
                'outings' => array_map(
                    static fn (int $index, ShownOuting $outing): array
                        => self::outing($index + 1, $outing, $line, $page),
                    array_keys($outings),
                    $outings,
                ),
            ],
            SitePosition::of($state, $last),
            SiteParts::pictures($photos, $page),
            $cover === null ? null : $page->pictureOf($cover->photo->id),
        );
    }

    /** @return list<ShownOuting> those that may be seen, with what the services said */
    private static function outings(Trail $trail, TrailLine $line, SiteSource $source, DateTimeImmutable $now): array
    {
        $activities = array_values(array_filter($source->activities, static fn (Activity $activity): bool
            => $trail->has($activity->id)
                && !$activity->isVirtual()
                && $activity->isLongOver($trail->zone, $now)));
        $corridor = $activities === [] ? null : Corridor::of($line);
        $outings = [];
        foreach ($activities as $activity) {
            $passage = $corridor?->passageOf($activity) ?? new Passage(0.0, [], 0.0, []);
            $along = new AlongTrail($line, $passage);
            $answer = $trail->answer($activity->id);
            $outings[] = new ShownOuting(
                $activity,
                Day::of($activity->startedAt, $trail->zone),
                $passage,
                $passage->stagesOf($line),
                $answer->note ?? Words::none(),
                array_map(static function (Photo $photo) use ($source, $activities, $along): TrailPhoto {
                    $place = $source->placeOf($photo, $activities);

                    return new TrailPhoto($photo, $place, $place === null ? null : $along->pointAt($place));
                }, SiteParts::chosen($answer?->photos, $source)),
                0,
                true,
                $answer?->mainPhoto,
            );
        }

        return $outings;
    }

    /** @return list<ShownPhoto> */
    private static function photosOf(ShownOuting $outing): array
    {
        return array_map(self::asShown(...), $outing->photos);
    }

    /** Nothing can be written under a photo of a trail yet. */
    private static function asShown(TrailPhoto $photo): ShownPhoto
    {
        return new ShownPhoto($photo->photo, Words::none(), $photo->place);
    }

    /** @return array<string, mixed> */
    private static function inShort(ShownTrail $shown, SitePage $page): array
    {
        $progress = $shown->progress;
        $stamps = array_keys($shown->line->stamps);
        $next = array_find($progress->stages, static fn (StageProgress $stage): bool => !$stage->isDone())?->stage;
        $last = array_last($shown->outings);
        $picture = $last === null ? null : SiteParts::cover(null, self::photosOf($last));

        return [
            'officialMeters' => $shown->trail->officialMeters,
            'doneStageCount' => $progress->doneStages(),
            'stampCount' => count($stamps),
            'passedStampCount' => count(array_filter(
                $stamps,
                static fn (int $stamp): bool => $shown->stampedOn($stamp) !== null,
            )),
            'stages' => array_map(static fn (StageProgress $stage): array => [
                'number' => $stage->stage->number,
                'distanceMeters' => $stage->stage->meters,
                'isDone' => $stage->isDone(),
                'doneShares' => self::shares($stage),
            ], $progress->stages),
            'heights' => self::heights($shown->line),
            'next' => $next === null ? null : [
                'number' => $next->number,
                'name' => $next->name->asString(),
                'distanceMeters' => $next->meters,
                'climbMeters' => $next->climbMeters(),
            ],
            'lastOuting' => $last === null ? null : [
                'name' => $last->activity->name,
                'day' => $last->day->asString(),
                'picture' => $picture === null ? null : SiteParts::picture($picture->photo, $page),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function stage(StageProgress $progress): array
    {
        $stage = $progress->stage;

        return [
            'number' => $stage->number,
            'name' => $stage->name->asString(),
            'distanceMeters' => $stage->meters,
            'climbMeters' => $stage->climbMeters(),
            'isDone' => $progress->isDone(),
            'doneParts' => array_map(
                static fn (array $part): array => ['from' => $part[0], 'to' => $part[1]],
                $progress->parts(),
            ),
            'route' => EncodedLine::of(array_map(
                static fn (array $point): array => [$point[0], $point[1]],
                $stage->points,
            )),
            'heights' => array_column($stage->points, 2),
        ];
    }

    /** @return array<string, mixed> */
    private static function outing(int $number, ShownOuting $outing, TrailLine $line, SitePage $page): array
    {
        $activity = $outing->activity;
        $main = $outing->mainPhoto();

        return [
            'number' => $number,
            'day' => $outing->day->asString(),
            'name' => $activity->name,
            'sport' => $activity->sport,
            'distanceMeters' => $activity->distanceMeters,
            'durationSeconds' => $activity->durationSeconds,
            'elevationGainMeters' => $activity->elevationGainMeters,
            'note' => $page->withNotes ? $outing->note->orNull() : null,
            'stages' => $outing->stages,
            'onTrailMeters' => $outing->passage->meters,
            'towns' => array_map(SiteParts::town(...), $activity->towns),
            'summits' => array_map(SiteParts::summit(...), $activity->summits),
            'photos' => array_map(static fn (TrailPhoto $photo): array => [
                'photo' => SiteParts::photo(self::asShown($photo), $page),
                'stage' => $photo->point === null ? null : $line->stageAt($photo->point)->number,
                'alongMeters' => $photo->point === null ? null : $line->metersTo($photo->point),
            ], $outing->photos),
            'mainPhotoId' => $main === null ? null : $page->pictureOf($main->photo->id),
        ];
    }

    /**
     * Each of its points stands for as much of the stage as any other.
     *
     * @return list<float> where each part that was done begins and ends, from 0 to 1
     */
    private static function shares(StageProgress $progress): array
    {
        $count = count($progress->stage->points);
        $shares = [];
        foreach ($progress->parts() as [$from, $to]) {
            $shares[] = round($from / $count, 4);
            $shares[] = round(($to + 1) / $count, 4);
        }

        return $shares;
    }

    /** @return list<int> the same distance apart, from its start to its end */
    private static function heights(TrailLine $line): array
    {
        $apart = $line->meters() / (self::HEIGHTS - 1);
        $heights = [];
        $before = 0.0;
        foreach ($line->stages as $number => $stage) {
            $last = count($stage->points) - 1;
            $isLast = $number === count($line->stages) - 1;
            while (count($heights) < self::HEIGHTS) {
                $along = count($heights) * $apart - $before;
                if ($along > $stage->meters && !$isLast) {
                    break;
                }
                $point = min((float) $last, $last * $along / $stage->meters);
                $low = $stage->points[(int) floor($point)][2] ?? 0;
                $high = $stage->points[(int) ceil($point)][2] ?? $low;
                $heights[] = (int) round($low + ($point - floor($point)) * ($high - $low));
            }
            $before += $stage->meters;
        }

        return $heights;
    }

    /**
     * The trail in lines, what is done and what is ahead. A stage that is done is done as a whole, as it counts.
     *
     * @return array{list<string>, list<string>}
     */
    private static function lines(TrailProgress $progress): array
    {
        $points = $isDone = [];
        foreach ($progress->stages as $stage) {
            $isBy = array_fill_keys($stage->points, true);
            foreach ($stage->stage->points as $number => [$latitude, $longitude]) {
                $points[] = [$latitude, $longitude];
                $isDone[] = $stage->isDone() || isset($isBy[$number]);
            }
        }
        $done = $ahead = [];
        $from = 0;
        foreach ($points as $i => $point) {
            if ($i < count($points) - 1 && $isDone[$i + 1] === $isDone[$from]) {
                continue;
            }
            if ($isDone[$from]) {
                $done[] = array_slice($points, $from, $i - $from + 1);
            } else {
                // up to the point on either side, so there is no gap between what is done and what is ahead
                $start = max(0, $from - 1);
                $ahead[] = array_slice($points, $start, $i + 2 - $start);
            }
            $from = $i + 1;
        }

        return [SiteParts::lines($done), SiteParts::lines($ahead)];
    }
}
