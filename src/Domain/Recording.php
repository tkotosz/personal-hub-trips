<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/**
 * What a trip needs of an activity's recording: the heights along its way, to draw them, and where it was when, to
 * place photos that do not know where they were taken. And when it ended.
 */
final readonly class Recording
{
    public const int HEIGHTS = 100;
    private const int PLACES = 500;

    /**
     * @param list<int> $heights in meters, the same distance apart from the start to the end; none when unknown
     * @param list<array{int, float, float}> $places the time (seconds since 1970), latitude and longitude
     * @param ?DateTimeImmutable $end of the last thing recorded, also where it was not known; null when nothing was
     */
    private function __construct(public array $heights, public array $places, public ?DateTimeImmutable $end)
    {
    }

    /**
     * @param list<int> $heights
     * @param list<array{int, float, float}> $places
     * @param ?DateTimeImmutable $end null: that of its last place (it was kept before the end was)
     */
    public static function fromStore(array $heights, array $places, ?DateTimeImmutable $end): self
    {
        $last = array_last($places);

        return new self($heights, $places, $end ?? ($last === null ? null : new SafeDateTimeImmutable("@$last[0]")));
    }

    /** @param list<TrackPoint> $points the first one first */
    public static function of(array $points): self
    {
        $places = [];
        $climbed = [];
        $before = $end = null;
        $meters = 0.0;
        foreach ($points as $point) {
            $end = max($end, $point->time);
            if ($point->position !== null) {
                $meters += $before?->metersTo($point->position) ?? 0.0;
                $before = $point->position;
                $places[] = [
                    $point->time->getTimestamp(),
                    round($point->position->latitude, 5),
                    round($point->position->longitude, 5),
                ];
            }
            if ($point->elevationMeters !== null) {
                $climbed[] = [$meters, $point->elevationMeters];
            }
        }

        return new self(self::evenly($climbed), self::fewer($places), $end);
    }

    /** Where it was at a time; null before its start and after its end. */
    public function at(DateTimeImmutable $time): ?Position
    {
        $second = $time->getTimestamp();
        $before = null;
        foreach ($this->places as [$then, $latitude, $longitude]) {
            if ($then >= $second) {
                if ($before === null) {
                    return $then === $second ? Position::fromTrusted($latitude, $longitude) : null;
                }
                $share = ($second - $before[0]) / max(1, $then - $before[0]);

                return Position::fromTrusted(
                    $before[1] + $share * ($latitude - $before[1]),
                    $before[2] + $share * ($longitude - $before[2]),
                );
            }
            $before = [$then, $latitude, $longitude];
        }

        return null;
    }

    /**
     * @param list<array{float, float}> $climbed how far along the way, and how high it was there
     * @return list<int>
     */
    private static function evenly(array $climbed): array
    {
        $length = $climbed === [] ? 0.0 : $climbed[count($climbed) - 1][0];
        if ($length <= 0.0) {
            return [];
        }
        $heights = [];
        $next = 0;
        for ($i = 0; $i < self::HEIGHTS; $i++) {
            $here = $length * $i / (self::HEIGHTS - 1);
            while ($next < count($climbed) - 1 && $climbed[$next][0] < $here) {
                $next++;
            }
            [$end, $high] = $climbed[$next];
            [$start, $low] = $climbed[max(0, $next - 1)];
            $share = $end > $start ? min(1.0, max(0.0, ($here - $start) / ($end - $start))) : 1.0;
            $heights[] = (int) round($low + $share * ($high - $low));
        }

        return $heights;
    }

    /**
     * @param list<array{int, float, float}> $places
     * @return list<array{int, float, float}>
     */
    private static function fewer(array $places): array
    {
        $count = count($places);
        if ($count <= self::PLACES) {
            return $places;
        }
        $fewer = [];
        for ($i = 0; $i < self::PLACES; $i++) {
            $fewer[] = $places[(int) round($i * ($count - 1) / (self::PLACES - 1))];
        }

        return $fewer;
    }
}
