<?php

declare(strict_types=1);

namespace App\Domain;

/** The water of a lake as its file has it, and the way suggested around it. */
final readonly class DrawnWater
{
    private const string SHORE = 'shore';
    private const string WAY = 'way';
    /** A line with fewer points closes around nothing. */
    private const int FEWEST_POINTS = 4;
    /** Water that is smaller is none: a line there and back, or a pond nobody can see on the map. */
    private const float LEAST_SQUARE_METERS = 100.0;

    /**
     * @param non-empty-list<list<array{float, float}>> $shores closed lines of latitudes and longitudes
     * @param list<list<array{float, float}>> $ways
     */
    private function __construct(private array $shores, private array $ways)
    {
    }

    /** @param list<DrawnStage> $tracks those with another name are passed over */
    public static function of(array $tracks): self|InvalidValue
    {
        $lines = [self::SHORE => [], self::WAY => []];
        foreach ($tracks as $track) {
            $name = trim($track->name);
            if (!isset($lines[$name]) || $track->points === []) {
                continue;
            }
            $line = [];
            foreach ($track->points as [$latitude, $longitude]) {
                if (Position::from($latitude, $longitude) instanceof InvalidValue) {
                    return self::invalid('INVALID', "A track named $name has a point that is not on earth.");
                }
                $line[] = [$latitude, $longitude];
            }
            if ($name === self::SHORE && !self::isClosed($line)) {
                return self::invalid('NOT_CLOSED', 'A track named shore does not end where it starts.');
            }
            $lines[$name][] = $line;
        }

        return $lines[self::SHORE] === []
            ? self::invalid('NO_SHORE', 'The file has no track named shore.')
            : new self($lines[self::SHORE], $lines[self::WAY]);
    }

    /**
     * Each line of the shore has to have water inside, also drawn with fewer points: nothing goes around the others.
     */
    public function withWater(int $loopMeters): self|InvalidValue
    {
        return array_any($this->shores, static fn (array $shore): bool
            => self::squareMeters(SimplerLine::ofLoop($shore, $loopMeters)) < self::LEAST_SQUARE_METERS)
                ? self::invalid('INVALID', 'A track named shore has no water inside.')
                : $this;
    }

    /** @return list<string> closed encoded lines (`EncodedLine`), as exact as a loop of that length needs */
    public function outline(int $loopMeters): array
    {
        return self::encoded($this->shores, $loopMeters);
    }

    /** @return list<string> encoded lines; none when the file suggests no way */
    public function way(int $loopMeters): array
    {
        return self::encoded($this->ways, $loopMeters);
    }

    /** @param list<array{float, float}> $line */
    private static function isClosed(array $line): bool
    {
        return count($line) >= self::FEWEST_POINTS && $line[0] === $line[count($line) - 1];
    }

    /** @param list<array{float, float}> $ring a closed line */
    private static function squareMeters(array $ring): float
    {
        $ground = FlatGround::at($ring[0][0]);
        $twice = 0.0;
        $before = [0.0, 0.0];
        foreach ($ring as [$latitude, $longitude]) {
            $point = $ground->meters($latitude - $ring[0][0], $longitude - $ring[0][1]);
            $twice += $before[0] * $point[1] - $before[1] * $point[0];
            $before = $point;
        }

        return abs($twice) / 2;
    }

    /**
     * @param list<list<array{float, float}>> $lines
     * @return list<string>
     */
    private static function encoded(array $lines, int $loopMeters): array
    {
        return array_map(
            static fn (array $line): string => EncodedLine::of(SimplerLine::ofLoop($line, $loopMeters)),
            $lines,
        );
    }

    private static function invalid(string $code, string $message): InvalidValue
    {
        return new InvalidValue('fileId', $code, $message);
    }
}
