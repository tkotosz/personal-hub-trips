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
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\AlongTrail;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use Psr\Clock\ClockInterface;

/** The trail's outings with their places and photos, and how far it is with them. */
final readonly class PutTogether
{
    public function __construct(
        private Activities $activities,
        private ReadRecordings $recordings,
        private Photos $photos,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CountedTrail $counted): ShownTrail
    {
        $trail = $counted->trail;
        $line = $counted->measured->line;
        // the owner may have said no to one in the meantime
        $outings = array_values(array_filter(
            $counted->measured->outings,
            static fn (OnTrail $outing): bool => $trail->has($outing->activity->id),
        ));
        $activities = $this->activities->withPlaces(array_map(
            static fn (OnTrail $outing): Activity => $outing->activity,
            $outings,
        ));
        // when exactly an older one ended does not matter to anyone: its recording is not read for that
        $recordings = $this->recordings->of(array_values(array_filter($activities, fn (Activity $activity): bool
            => !$activity->isFromLongAgo($this->clock->now()))));
        $activities = array_map(static fn (Activity $activity): Activity
            => $activity->endingWith($recordings[$activity->id->asString()] ?? null), $activities);
        // what was said about activities that are gone is not on the page
        $there = $trail->onlyWith($activities);
        $photos = $this->photos->of($there->photos());
        $shown = [];
        foreach ($outings as $number => $outing) {
            $answer = $trail->answer($outing->activity->id) ?? TrailAnswer::of($outing->activity->id, true);
            $shown[] = new ShownOuting(
                $activities[$number] ?? $outing->activity,
                Day::of($outing->activity->startedAt, $trail->zone),
                $outing->passage,
                $outing->passage->stagesOf($line),
                $answer->note,
                $this->photosOf($outing, $answer, $photos, $line),
                $counted->photos[$outing->activity->id->asString()] ?? 0,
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
     * @param array<string, Photo> $photos those that exist, by id
     * @return list<TrailPhoto>
     */
    private function photosOf(OnTrail $outing, TrailAnswer $answer, array $photos, TrailLine $line): array
    {
        $mine = array_values(array_filter(array_map(
            static fn (HubId $id): ?Photo => $photos[$id->asString()] ?? null,
            $answer->photos->photos ?? [],
        )));
        // only a photo that does not say where it was taken needs the recording
        $recordings = array_any($mine, static fn (Photo $photo): bool => $photo->position === null)
            ? $this->recordings->of([$outing->activity])
            : [];

        $along = $mine === [] ? null : new AlongTrail($line, $outing->passage);

        return array_map(static function (Photo $photo) use ($recordings, $along): TrailPhoto {
            $place = $photo->place($recordings);

            return new TrailPhoto($photo, $place, $place === null ? null : $along?->pointAt($place));
        }, $mine);
    }

    /** @param array<string, Photo> $photos */
    private static function cover(Trail $trail, array $photos): ?Photo
    {
        $cover = $trail->coverPhoto();

        return $cover === null ? null : $photos[$cover->asString()] ?? array_values($photos)[0] ?? null;
    }
}
