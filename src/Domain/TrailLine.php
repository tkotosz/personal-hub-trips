<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a trail goes: its stages from its start to its end, and its stamping points. */
final readonly class TrailLine
{
    private const int MOST_STAGES = 200;
    private const int MOST_METERS = 10_000_000;
    private const int HIGHEST_NUMBER = 9999;
    /** Farther up or down than any place on earth. */
    private const float HIGHEST_METERS = 12_000.0;

    /**
     * @param non-empty-list<TrailStage> $stages
     * @param list<TrailStamp> $stamps in the order they come along the trail
     */
    private function __construct(public array $stages, public array $stamps)
    {
    }

    /**
     * @param list<DrawnStage> $stages
     * @param list<DrawnStamp> $stamps
     */
    public static function drawn(array $stages, array $stamps): self|InvalidValue
    {
        $made = [];
        $meters = 0.0;
        foreach (array_slice($stages, 0, self::MOST_STAGES + 1) as $i => $stage) {
            $before = $made[$i - 1] ?? null;
            $next = self::stage($stage, $stage->number ?? ($before === null ? 1 : $before->number + 1));
            if ($next instanceof InvalidValue) {
                return $next;
            }
            if ($before !== null && $next->number <= $before->number) {
                return self::invalid('NOT_IN_ORDER', 'The stages are not in the order of their numbers.');
            }
            $made[] = $next;
            $meters += $next->meters;
            if ($meters > self::MOST_METERS) {
                break;
            }
        }
        if ($made === [] || count($made) > self::MOST_STAGES || $meters > self::MOST_METERS) {
            return self::invalid('NO_LINE', sprintf(
                'A trail has 1 to %d stages (tracks of the file), and at most %d km.',
                self::MOST_STAGES,
                self::MOST_METERS / 1000,
            ));
        }

        return self::withStamps(new self($made, []), $stamps);
    }

    /**
     * @param non-empty-list<TrailStage> $stages
     * @param list<TrailStamp> $stamps
     */
    public static function fromStore(array $stages, array $stamps): self
    {
        return new self($stages, $stamps);
    }

    public function meters(): float
    {
        return array_sum(array_map(static fn (TrailStage $stage): float => $stage->meters, $this->stages));
    }

    /** @return list<array{float, float, int}> of all stages, from the trail's start to its end */
    public function points(): array
    {
        return array_merge(...array_map(static fn (TrailStage $stage): array => $stage->points, $this->stages));
    }

    /**
     * The point nearest to a place.
     *
     * @param list<int> $among only one of these
     * @return ?int null when none of them is that near
     */
    public function nearest(Position $place, array $among, float $withinMeters): ?int
    {
        return self::nearestOf($this->points(), $place, $among, $withinMeters);
    }

    /** How far from the trail's start a point is. */
    public function metersTo(int $point): float
    {
        $meters = 0.0;
        foreach ($this->stages as $stage) {
            $last = count($stage->points) - 1;
            if ($point <= $last) {
                return $meters + $stage->meters * max(0, $point) / $last;
            }
            $meters += $stage->meters;
            $point -= $last + 1;
        }

        return $meters;
    }

    /** The stage a point is on. */
    public function stageAt(int $point): TrailStage
    {
        foreach ($this->stages as $stage) {
            if ($point < count($stage->points)) {
                return $stage;
            }
            $point -= count($stage->points);
        }

        return $this->stages[count($this->stages) - 1];
    }

    private static function stage(DrawnStage $drawn, int $number): TrailStage|InvalidValue
    {
        if ($number > self::HIGHEST_NUMBER) {
            return self::invalid('NOT_IN_ORDER', sprintf('A stage has a number up to %d.', self::HIGHEST_NUMBER));
        }
        $name = Name::from($drawn->name);
        if ($name instanceof InvalidValue) {
            return self::invalid('NO_NAME', "Stage $number has no name of 1 to 120 characters.");
        }
        $line = [];
        foreach ($drawn->points as [$latitude, $longitude, $height]) {
            if ($height === null || abs($height) > self::HIGHEST_METERS) {
                return self::invalid('NO_HEIGHTS', "Stage $number has points without a height that can be.");
            }
            if (Position::from($latitude, $longitude) instanceof InvalidValue) {
                return self::invalid('NO_LINE', "Stage $number has a point that is not on earth.");
            }
            $line[] = [$latitude, $longitude, $height];
        }

        return TrailStage::along($number, $name, $line);
    }

    /** @param list<DrawnStamp> $drawn */
    private static function withStamps(self $line, array $drawn): self|InvalidValue
    {
        $points = $line->points();
        $stamps = [];
        foreach ($drawn as $stamp) {
            $name = Name::from($stamp->name);
            $place = Position::from($stamp->latitude, $stamp->longitude);
            if ($name instanceof InvalidValue || $place instanceof InvalidValue) {
                return self::invalid('NO_NAME', 'A stamping point has no name of 1 to 120 characters, or no place.');
            }
            $nearest = self::nearestOf($points, $place, array_keys($points), INF);
            $stamps[] = new TrailStamp($name, $place, $nearest ?? 0);
        }
        usort($stamps, static fn (TrailStamp $a, TrailStamp $b): int => $a->point <=> $b->point);

        return new self($line->stages, $stamps);
    }

    /**
     * @param list<array{float, float, int}> $points
     * @param list<int> $among
     */
    private static function nearestOf(array $points, Position $place, array $among, float $withinMeters): ?int
    {
        $flat = FlatGround::at($place->latitude);
        $nearest = null;
        $least = $withinMeters * $withinMeters;
        foreach ($among as $number) {
            [$latitude, $longitude] = $points[$number];
            $squared = $flat->squaredMeters(
                $latitude - $place->latitude,
                $longitude - $place->longitude,
            );
            if ($squared < $least) {
                $least = $squared;
                $nearest = $number;
            }
        }

        return $nearest;
    }

    private static function invalid(string $code, string $message): InvalidValue
    {
        return new InvalidValue('fileId', $code, $message);
    }
}
