<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Component;

use App\Application\ShowLakes\Data\AskedLakes;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ReadModel\ShownLap;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\DrawnLake;
use App\Domain\DrawnLap;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Words;

/** Each lake with its laps as they were ridden, and their photos. */
final readonly class PutTogether
{
    public function __construct(private LapFinder $finder, private Photos $photos)
    {
    }

    public function __invoke(AskedLakes $asked): ShownLakes
    {
        $found = $asked->found;
        $drawn = array_map(
            fn (Lake $lake): DrawnLake => DrawnLake::of($lake, $asked->activities, $this->finder),
            $found->lakes,
        );
        $counts = $found->query->withPhotoCounts ? $this->counts($found->lakes, $drawn) : [];
        $photos = $asked->photos->answer();
        $show = static fn (DrawnLap $lap): ShownLap => new ShownLap(
            $lap,
            self::photosOf($lap, $photos),
            $counts[$lap->lap->id->asString()] ?? null,
        );

        return new ShownLakes($found->list, array_map(static fn (Lake $lake, DrawnLake $drawn): ShownLake
            => new ShownLake(
                $lake,
                $drawn,
                array_map($show, $drawn->laps),
                array_map($show, $drawn->leftOut),
                $found->pages[$lake->id->asString()] ?? null,
            ), $found->lakes, $drawn));
    }

    /**
     * Of all laps in one question.
     *
     * @param list<Lake> $lakes
     * @param list<DrawnLake> $drawn
     * @return array<string, int> by the lap's id
     */
    private function counts(array $lakes, array $drawn): array
    {
        $spans = [];
        foreach ($drawn as $number => $lake) {
            foreach ([...$lake->laps, ...$lake->leftOut] as $lap) {
                $spans[$lap->lap->id->asString()] = $lap->found->spanOfChoice($lakes[$number]->zone);
            }
        }

        return array_combine(array_keys($spans), $this->photos->count(array_values($spans))->answer());
    }

    /**
     * @param array<string, Photo> $photos those that exist, by id
     * @return list<ShownPhoto>
     */
    private static function photosOf(DrawnLap $lap, array $photos): array
    {
        $shown = [];
        foreach ($lap->lap->photos->photos ?? [] as $id) {
            $photo = $photos[$id->asString()] ?? null;
            if ($photo !== null) {
                $shown[] = new ShownPhoto($photo, Words::none(), $photo->position);
            }
        }

        return $shown;
    }
}
