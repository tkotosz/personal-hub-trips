<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * What a trip needs of an activity's recording: the heights along its way, to draw them, and where it was when, to
 * place photos that do not know where they were taken. And when it ended.
 */
final readonly class Recording
{
    /** Each fifth of them is one of a hundred (`hundredOf()`). */
    public const int HEIGHTS = 496;
    private const int PLACES = 500;
    /** People stop the watch where they arrive, and then take the photo. */
    private const float NEAR_METERS = 300.0;

    /**
     * @param list<int> $heights in meters, the same distance apart from the start to the end; none when unknown
     * @param list<array{int, float, float, int}> $places the time (seconds since 1970), latitude, longitude, and the
     *     meters from the start
     * @param ?DateTimeImmutable $end of the last thing recorded, also where it was not known; null when nothing was
     */
    private function __construct(public array $heights, public array $places, public ?DateTimeImmutable $end)
    {
    }

    /**
     * @param list<int> $heights
     * @param list<array{int, float, float, int}> $places
     */
    public static function fromStore(array $heights, array $places, ?DateTimeImmutable $end): self
    {
        return new self($heights, $places, $end);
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
                    (int) round($meters),
                ];
            }
            if ($point->elevationMeters !== null) {
                $climbed[] = [$meters, $point->elevationMeters];
            }
        }

        return new self(self::evenly($climbed), self::fewer($places), $end);
    }

    /**
     * As many as the page of a longer trip has.
     *
     * @param list<int> $heights
     * @return list<int> as they are when there are not `HEIGHTS` of them: some were kept before there were more
     */
    public static function hundredOf(array $heights): array
    {
        return count($heights) !== self::HEIGHTS ? $heights : array_values(array_filter(
            $heights,
            static fn (int $number): bool => $number % 5 === 0,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** Where it was at a time; null before its start and after its end. */
    public function at(DateTimeImmutable $time): ?Position
    {
        $around = $this->around($time->getTimestamp());
        if ($around === null) {
            return null;
        }
        [$before, $after, $share] = $around;

        return Position::fromTrusted(
            $before[1] + $share * ($after[1] - $before[1]),
            $before[2] + $share * ($after[2] - $before[2]),
        );
    }

    /**
     * How much of its way was done when something was there, from 0 to 1. The time decides, also for what says itself
     * where it was: on a way out and back the same place comes twice. Before its start and after its end, what was near
     * them counts as there.
     *
     * @return ?float null where nobody knows
     */
    public function shareAt(DateTimeImmutable $time, ?Position $position): ?float
    {
        [$first, $last] = [array_first($this->places), array_last($this->places)];
        if ($first === null || $last === null || $last[3] === 0) {
            return null;
        }
        $second = $time->getTimestamp();
        $around = $this->around($second);
        if ($around !== null) {
            [$before, $after, $share] = $around;

            return ($before[3] + $share * ($after[3] - $before[3])) / $last[3];
        }
        $isBefore = $second < $first[0];
        [, $latitude, $longitude] = $isBefore ? $first : $last;
        $away = $position?->metersTo(Position::fromTrusted($latitude, $longitude));

        return $away === null || $away > self::NEAR_METERS ? null : ($isBefore ? 0.0 : 1.0);
    }

    /** How long before its start or after its end a time is, in seconds; 0 during it. */
    public function secondsFrom(DateTimeImmutable $time): int
    {
        $second = $time->getTimestamp();
        [$first, $last] = [array_first($this->places)[0] ?? $second, array_last($this->places)[0] ?? $second];

        return max(0, $first - $second, $second - $last);
    }

    /**
     * @return ?array{array{int, float, float, int}, array{int, float, float, int}, float} the places before and after a
     *     time, and how much of the time between them had passed; null before the first and after the last one
     */
    private function around(int $second): ?array
    {
        $before = null;
        foreach ($this->places as $place) {
            if ($place[0] >= $second) {
                $before ??= $place[0] === $second ? $place : null;

                return $before === null
                    ? null
                    : [$before, $place, ($second - $before[0]) / max(1, $place[0] - $before[0])];
            }
            $before = $place;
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
     * @param list<array{int, float, float, int}> $places
     * @return list<array{int, float, float, int}>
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
