<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use function Safe\preg_match;
use function Safe\preg_replace;
use function Safe\preg_split;

/**
 * How places come onto the track for Garmin Connect, which leaves out every one that is beside it. The rules are in
 * `docs/format.md` of github.com/tkotosz/gpx, "For Garmin", and both are tested with the same example.
 */
final readonly class OntoTrack
{
    /** A point of the track this near along the way is taken. */
    private const float NEAR_POINT_METERS = 10.0;
    /** Two places are this far apart along the way, or a device shows only one. */
    private const float APART_METERS = 30.0;
    /** Nearer to the way than this, a side and a distance say nothing. */
    private const float BESIDE_METERS = 30.0;
    /** The direction of the way is taken over this many meters to both sides. */
    private const float DIRECTION_METERS = 20.0;
    private const float EXACT_METERS = 0.01;

    /** @param list<?float> $heights of each point of the way */
    private function __construct(private MeasuredWay $way, private array $heights)
    {
    }

    /**
     * @param list<list<array{float, float, ?float}>> $pieces of the track: latitude, longitude and height
     * @param list<GpxPlace> $places on the way, in the order of the file
     * @param list<bool> $stays which of them are on a point of the track already, and stay as they are
     * @return list<?MovedPlace> null for one that stays
     */
    public static function moved(array $pieces, array $places, array $stays): array
    {
        $track = new self(
            MeasuredWay::of(array_map(static fn (array $piece): array
                => array_map(static fn (array $point): array => [$point[0], $point[1]], $piece), $pieces)),
            array_column(array_merge(...$pieces), 2),
        );
        $passes = $track->way->places(array_map(static fn (GpxPlace $place): array => $place->leftFor(), $places));
        $order = array_keys($passes);
        // those that stay first: nobody else can move them; then the nearest
        usort($order, static fn (int $a, int $b): int
            => [!$stays[$a], $passes[$a]['away'], $a] <=> [!$stays[$b], $passes[$b]['away'], $b]);

        $taken = [];
        $moved = array_fill(0, count($places), null);
        foreach ($order as $i) {
            ['along' => $along, 'away' => $away] = $passes[$i];
            if ($stays[$i]) {
                $taken[] = $along;
                continue;
            }
            $place = $places[$i];
            $spot = $track->freeSpot($along, $taken, $place->leftFor());
            $taken[] = $spot->along;
            $meters = $place->metersFromTurnoff() ?? $away;
            $side = match (true) {
                $meters < self::BESIDE_METERS => '',
                $track->isLeft($along, $place) => 'L',
                default => 'R',
            };
            $moved[$i] = $spot->saying(self::name($place, $side, $meters), self::text($place, $side, $meters));
        }

        return array_values($moved);
    }

    /**
     * The spot nearest to a distance with room around it: there, or back along the way, or else forward.
     *
     * @param list<float> $taken
     * @param array{float, float} $place
     */
    private function freeSpot(float $along, array $taken, array $place): MovedPlace
    {
        // a little less than asked for, as the numbers are not exact
        $inTheWay = static fn (float $at): array => array_filter($taken, static fn (float $other): bool
            => abs($other - $at) < self::APART_METERS - self::EXACT_METERS);
        $first = $this->spotAt($along, self::NEAR_POINT_METERS, $place);
        if ($inTheWay($first->along) === []) {
            return $first;
        }
        $length = $this->way->length();
        foreach ([false, true] as $isForward) {
            $at = $first->along;
            while ($at >= 0 && $at <= $length && ($near = $inTheWay($at)) !== []) {
                $at = $isForward ? max($near) + self::APART_METERS : min($near) - self::APART_METERS;
            }
            if ($at >= 0 && $at <= $length) {
                return $this->spotAt($at, self::EXACT_METERS, $place);
            }
        }

        // a way too short for all of them
        return $first;
    }

    /**
     * The point of the track at a distance: one that is so near, or a new one. Where the track is interrupted two
     * points have the same distance: the one nearer to the place is meant.
     *
     * @param array{float, float} $place
     */
    private function spotAt(float $along, float $near, array $place): MovedPlace
    {
        [$points, $distances, $starts] = [$this->way->points, $this->way->along, $this->way->starts];
        $low = $this->way->pointBefore($along);
        if (
            $low > 0 && isset($starts[$low]) && $along - $distances[$low] < self::EXACT_METERS
            && MeasuredWay::meters($points[$low - 1], $place) < MeasuredWay::meters($points[$low], $place)
        ) {
            $low--;
        }
        $next = $low + 1;
        if (!isset($points[$next]) || isset($starts[$next])) {
            return $this->ofPoint($low);
        }
        [$before, $after] = [$along - $distances[$low], $distances[$next] - $along];
        if (min($before, $after) <= $near) {
            return $this->ofPoint($before <= $after ? $low : $next);
        }
        [$latitude, $longitude] = $this->way->positionAt($along);
        [$a, $b] = [$this->heights[$low], $this->heights[$next]];

        return new MovedPlace(
            $low,
            true,
            round($latitude, 6),
            round($longitude, 6),
            $a === null || $b === null ? null : round($a + ($b - $a) * $before / ($before + $after), 1),
            $along,
        );
    }

    private function ofPoint(int $i): MovedPlace
    {
        [$latitude, $longitude] = $this->way->points[$i];

        return new MovedPlace($i, false, $latitude, $longitude, $this->heights[$i], $this->way->along[$i]);
    }

    private function isLeft(float $along, GpxPlace $place): bool
    {
        $from = $this->way->positionAt(max(0.0, $along - self::DIRECTION_METERS));
        $to = $this->way->positionAt(min($this->way->length(), $along + self::DIRECTION_METERS));
        $at = $this->way->positionAt($along);

        return ($to[1] - $from[1]) * ($place->latitude - $at[0])
            - ($to[0] - $from[0]) * ($place->longitude - $at[1]) > 0;
    }

    /** What is important comes first, as devices cut off the end: R,Shop,220m,Spar */
    private static function name(GpxPlace $place, string $side, float $meters): string
    {
        $word = $place->kind->word();
        $own = str_replace(', ', ',', self::ownName(trim($place->name), $place->kind));
        $away = match (true) {
            $side === '' => '',
            $meters < 950 => (int) round($meters / 10) * 10 . 'm',
            default => number_format($meters / 1000, 1, '.', '') . 'km',
        };
        $parts = $word === '' ? [$side, $own, $away] : [$side, $word, $away, $own];

        return implode(',', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /** The name without what the kind says already. Empty when it says no more than that. */
    private static function ownName(string $name, PlaceKind $kind): string
    {
        $isGeneric = static fn (string $words): bool => in_array(mb_strtolower($words), $kind->generic(), true);
        // as in "Drinking water: Old tap" and "Beach, Cala Petita"
        [$first, $rest] = [...preg_split('/[:,] /', $name, 2), ''];
        $own = $rest !== '' && $isGeneric($first) ? $rest : $name;
        if ($isGeneric($own)) {
            return '';
        }
        [$first, $rest] = [...explode(' ', $own, 2), ''];

        return $rest !== '' && $isGeneric($first) ? trim($rest) : $own;
    }

    private static function text(GpxPlace $place, string $side, float $meters): string
    {
        // links and bold words are plain there
        $note = trim(preg_replace(
            ['/\[([^\]]*)\]\([^)\s]*\)/u', '/\*\*(.+?)\*\*/u'],
            '$1',
            $place->note,
        ));
        $parts = [
            $side === '' ? '' : sprintf(
                '%d m to the %s, at %.5F, %.5F.',
                (int) round($meters),
                $side === 'L' ? 'left' : 'right',
                $place->latitude,
                $place->longitude,
            ),
            $note === '' || preg_match('/[.!?…]$/u', $note) === 1 ? $note : "$note.",
            $place->opening === '' ? '' : "Open: $place->opening",
        ];

        return implode(' ', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
