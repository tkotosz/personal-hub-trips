<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Component;

use App\Application\ReadRecordings;
use App\Application\ShowTrail\Data\CountedTrail;
use App\Application\ShowTrail\Data\OnTrail;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;

/** The trail's outings with their places and photos, and how far it is with them. */
final readonly class PutTogether
{
    /** A photo from farther away is of the outing, but at no place along the trail. */
    private const float AT_THE_TRAIL_METERS = 1000.0;

    public function __construct(
        private Activities $activities,
        private ReadRecordings $recordings,
        private Photos $photos,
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

        // where the trail comes by a place twice, it was taken on the part that was walked then
        $walked = $mine === [] ? [] : $outing->passage->pointsAbout($line);

        return array_map(static function (Photo $photo) use ($recordings, $outing, $walked, $line): TrailPhoto {
            $place = $photo->place($recordings);

            return new TrailPhoto($photo, $place, $place === null ? null : (
                $line->nearest($place, $walked, self::AT_THE_TRAIL_METERS)
                    ?? $line->nearest($place, $outing->passage->points, self::AT_THE_TRAIL_METERS)
            ));
        }, $mine);
    }

    /** @param array<string, Photo> $photos */
    private static function cover(Trail $trail, array $photos): ?Photo
    {
        $cover = $trail->coverPhoto();

        return $cover === null ? null : $photos[$cover->asString()] ?? array_values($photos)[0] ?? null;
    }
}
