<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Name;
use App\Domain\Position;
use App\Domain\TrailLine;
use App\Domain\TrailStage;
use App\Domain\TrailStamp;
use App\Infrastructure\Json;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The line of a trail as JSON (migrations/003-trails.sql). */
final readonly class StoredLine
{
    public static function write(TrailLine $line): string
    {
        return json_encode([
            'stages' => array_map(static fn (TrailStage $stage): array => [
                'number' => $stage->number,
                'name' => $stage->name->asString(),
                'meters' => $stage->meters,
                'points' => $stage->points,
            ], $line->stages),
            'stamps' => array_map(static fn (TrailStamp $stamp): array => [
                'name' => $stamp->name->asString(),
                'latitude' => $stamp->position->latitude,
                'longitude' => $stamp->position->longitude,
                'point' => $stamp->point,
            ], $line->stamps),
        ]);
    }

    public static function read(string $json): TrailLine
    {
        $line = Json::object(json_decode($json, true));
        $stages = array_map(static fn (Json $stage): TrailStage => new TrailStage(
            (int) $stage->number('number'),
            Name::fromTrusted($stage->text('name')),
            $stage->number('meters'),
            self::points($stage),
        ), $line->list('stages'));

        return TrailLine::fromStore(
            $stages === [] ? throw new RuntimeException('A stored line has no stages') : $stages,
            array_map(static fn (Json $stamp): TrailStamp => new TrailStamp(
                Name::fromTrusted($stamp->text('name')),
                Position::fromTrusted($stamp->number('latitude'), $stamp->number('longitude')),
                (int) $stamp->number('point'),
            ), $line->list('stamps')),
        );
    }

    /** @return non-empty-list<array{float, float, int}> */
    private static function points(Json $stage): array
    {
        $points = [];
        foreach ($stage->rows('points') as $point) {
            [$latitude, $longitude, $height] = [$point[0] ?? null, $point[1] ?? null, $point[2] ?? null];
            if (!is_numeric($latitude) || !is_numeric($longitude) || !is_int($height)) {
                throw new RuntimeException('A stored point of a trail is not one');
            }
            $points[] = [(float) $latitude, (float) $longitude, $height];
        }

        return $points === [] ? throw new RuntimeException('A stored stage has no points') : $points;
    }
}
