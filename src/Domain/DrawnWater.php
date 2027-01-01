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

    /**
     * @param list<list<array{float, float}>> $lines
     * @return list<string>
     */
    private static function encoded(array $lines, int $loopMeters): array
    {
        $meters = max(5.0, min(30.0, $loopMeters / 4000));

        return array_map(
            static fn (array $line): string => EncodedLine::of(SimplerLine::of($line, $meters)),
            $lines,
        );
    }

    private static function invalid(string $code, string $message): InvalidValue
    {
        return new InvalidValue('fileId', $code, $message);
    }
}
