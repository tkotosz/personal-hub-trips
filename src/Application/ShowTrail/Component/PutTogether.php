<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\PlannedOutings;
use App\Application\ReadRecordings;
use App\Application\ShowTrail\Data\CountedTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\AlongTrail;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Recording;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use Psr\Clock\ClockInterface;

/** The trail's outings with their places and photos, and how far it is with them. */
final readonly class PutTogether
{
    public function __construct(
        private ReadRecordings $recordings,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CountedTrail $counted): ShownTrail
    {
        $trail = $counted->trail;
        $line = $counted->measured->line;
        // the owner may have said no to one in the meantime
        $outings = array_values(array_filter(
            $counted->outings,
            static fn (OnTrail $outing): bool => $trail->has($outing->activity->id),
        ));
        // what was said about activities that are gone is not on the page
        $there = $trail->onlyWith(array_map(static fn (OnTrail $outing): Activity => $outing->activity, $outings));
        $onPage = array_map(static fn (HubId $id): string => $id->asString(), $there->photos());
        $photos = array_intersect_key($counted->photos->answer(), array_flip($onPage));
        $recordings = $this->recordingsFor($trail, $outings, $photos);
        $shown = [];
        foreach ($outings as $outing) {
            $recording = $recordings[$outing->activity->id->asString()] ?? null;
            $answer = $trail->answer($outing->activity->id) ?? TrailAnswer::of($outing->activity->id, true);
            $shown[] = new ShownOuting(
                // when exactly an older one ended does not matter to anyone
                $outing->activity->endingWith(
                    $outing->activity->isFromLongAgo($this->clock->now()) ? null : $recording,
                ),
                Day::of($outing->activity->startedAt, $trail->zone),
                $outing->passage,
                $outing->passage->stagesOf($line),
                $answer->note,
                self::photosOf($outing, $answer, $photos, $line, $recording),
                $counted->counts[$outing->activity->id->asString()] ?? 0,
                $answer->photos?->isChosen() === true,
                $answer->mainPhoto,
                PlannedOutings::of($counted->measured->planned, $outing->activity)?->id,
            );
        }

        return new ShownTrail(
            $trail,
            $line,
            TrailProgress::of($line, array_map(static fn (OnTrail $outing) => $outing->passage, $outings)),
            $shown,
            $counted->measured->asked,
            $counted->measured->declined,
            self::cover($there, $photos),
            $counted->measured->site,
            $counted->measured->siteSource,
            array_values(array_filter($counted->measured->planned, fn (PlannedTrip $trip): bool
                => $trip->period->stateAt($this->clock->now(), $trip->zone) !== AdventureState::Finished)),
        );
    }

    /**
     * The recordings the page needs, read at once: of outings that may have ended only now, and of those with a photo
     * that does not say where it was taken.
     *
     * @param list<OnTrail> $outings
     * @param array<string, Photo> $photos by id
     * @return array<string, Recording> by the activity's id
     */
    private function recordingsFor(Trail $trail, array $outings, array $photos): array
    {
        $needed = array_filter($outings, fn (OnTrail $outing): bool
            => !$outing->activity->isFromLongAgo($this->clock->now())
                || array_any(
                    self::chosen($trail->answer($outing->activity->id), $photos),
                    static fn (Photo $photo): bool => $photo->position === null,
                ));

        return $this->recordings->of(array_values(array_map(
            static fn (OnTrail $outing): Activity => $outing->activity,
            $needed,
        )));
    }

    /**
     * @param array<string, Photo> $photos those that exist, by id
     * @return list<TrailPhoto>
     */
    private static function photosOf(
        OnTrail $outing,
        TrailAnswer $answer,
        array $photos,
        TrailLine $line,
        ?Recording $recording,
    ): array {
        $mine = self::chosen($answer, $photos);
        $along = $mine === [] ? null : new AlongTrail($line, $outing->passage);
        $recordings = $recording === null ? [] : [$outing->activity->id->asString() => $recording];

        return array_map(static function (Photo $photo) use ($recordings, $along): TrailPhoto {
            $place = $photo->place($recordings);

            return new TrailPhoto($photo, $place, $place === null ? null : $along?->pointAt($place));
        }, $mine);
    }

    /**
     * @param array<string, Photo> $photos those that exist, by id
     * @return list<Photo> those of an outing
     */
    private static function chosen(?TrailAnswer $answer, array $photos): array
    {
        return array_values(array_filter(array_map(
            static fn (HubId $id): ?Photo => $photos[$id->asString()] ?? null,
            $answer->photos->photos ?? [],
        )));
    }

    /** @param array<string, Photo> $photos */
    private static function cover(Trail $trail, array $photos): ?Photo
    {
        $cover = $trail->coverPhoto();

        return $cover === null ? null : $photos[$cover->asString()] ?? array_values($photos)[0] ?? null;
    }
}
