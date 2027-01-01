<?php

declare(strict_types=1);

namespace App\Domain;

/** From where to where lines go, in degrees: enough to see that they never come near a place. */
final readonly class LineBox
{
    private function __construct(public float $south, public float $west, public float $north, public float $east)
    {
    }

    /** @param list<string> $lines encoded ones (`EncodedLine`); without a point the box holds nothing */
    public static function around(array $lines): self
    {
        $south = $west = INF;
        $north = $east = -INF;
        foreach ($lines as $line) {
            foreach (EncodedLine::read($line) as [$latitude, $longitude]) {
                $south = min($south, $latitude);
                $north = max($north, $latitude);
                $west = min($west, $longitude);
                $east = max($east, $longitude);
            }
        }

        return new self($south, $west, $north, $east);
    }
}
