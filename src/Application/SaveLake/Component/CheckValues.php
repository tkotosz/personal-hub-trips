<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Component;

use App\Application\FindLake;
use App\Application\SaveLake\Data\CheckedLake;
use App\Application\SaveLake\Data\LakeToSave;
use App\Application\SaveLake\Data\LakeValues;
use App\Domain\DrawnWater;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Name;
use App\Domain\NoSuchLake;
use App\Domain\TimeZone;
use App\Domain\TrailFiles;
use App\Domain\Words;
use Psr\Clock\ClockInterface;

/** All of what was given, before anything changes. */
final readonly class CheckValues
{
    private const float SHORTEST_METERS = 1_000.0;
    private const float LONGEST_METERS = 5_000_000.0;

    public function __construct(
        private FindLake $find,
        private Lakes $lakes,
        private TrailFiles $files,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LakeToSave $command): CheckedLake|InvalidValue|NoSuchLake
    {
        $lake = $command->id === null ? null : $this->find->by($command->id);
        if ($lake instanceof NoSuchLake) {
            return $lake;
        }
        $name = $command->name === null ? null : Name::from($command->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $loopMeters = $command->loopMeters === null ? null : self::length($command->loopMeters);
        if ($loopMeters instanceof InvalidValue) {
            return $loopMeters;
        }
        $zone = $command->timeZone === null ? null : TimeZone::from($command->timeZone);
        if ($zone instanceof InvalidValue) {
            return $zone;
        }
        $text = $command->text === null ? null : Words::line($command->text, 'text');
        if ($text instanceof InvalidValue) {
            return $text;
        }
        $spot = $command->spotId === null ? null : HubId::from($command->spotId, 'spotId');
        if ($spot instanceof InvalidValue) {
            return $spot;
        }
        $old = $lake ?? $this->blank($name, $loopMeters, $zone, $command->fileId);
        if ($old instanceof InvalidValue) {
            return $old;
        }
        $drawn = $command->fileId === null ? null : $this->read($command->fileId, $loopMeters ?? $old->loopMeters);

        return $drawn instanceof InvalidValue ? $drawn : new CheckedLake(
            $old,
            $lake === null,
            new LakeValues($name, $loopMeters, $zone, $text, $drawn, $spot, $command->hasPage),
        );
    }

    /** A new lake, still without its water. */
    private function blank(?Name $name, ?int $loopMeters, ?TimeZone $zone, ?string $fileId): Lake|InvalidValue
    {
        return match (true) {
            $name === null => self::missing('name'),
            $loopMeters === null => self::missing('loopMeters'),
            $zone === null => self::missing('timeZone'),
            $fileId === null => self::missing('fileId'),
            default => new Lake(
                $this->lakes->nextId(),
                $name,
                $loopMeters,
                $zone,
                Words::none(),
                false,
                null,
                [],
                [],
                $this->clock->now(),
            ),
        };
    }

    private function read(string $fileId, int $loopMeters): DrawnWater|InvalidValue
    {
        $file = HubId::from($fileId, 'fileId');
        $drawn = $file instanceof InvalidValue ? $file : $this->files->lake($file);

        return $drawn instanceof InvalidValue ? $drawn : $drawn->withWater($loopMeters);
    }

    private static function length(float $meters): int|InvalidValue
    {
        return $meters >= self::SHORTEST_METERS && $meters <= self::LONGEST_METERS
            ? (int) round($meters)
            : new InvalidValue('loopMeters', 'INVALID', 'The way around a lake is 1 to 5,000 km long.');
    }

    private static function missing(string $field): InvalidValue
    {
        return new InvalidValue($field, 'MISSING', 'A new lake needs a name, a length, a time zone and a file.');
    }
}
