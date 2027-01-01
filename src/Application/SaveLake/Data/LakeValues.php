<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Data;

use App\Domain\DrawnWater;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Name;
use App\Domain\TimeZone;
use App\Domain\Words;

/** What a lake gets; what is null stays as it is. */
final readonly class LakeValues
{
    public function __construct(
        public ?Name $name,
        public ?int $loopMeters,
        public ?TimeZone $zone,
        public ?Words $text,
        public ?DrawnWater $drawn,
        public ?HubId $spot,
        public ?bool $hasPage,
    ) {
    }

    /** Whether the laps may be others then. */
    public function touchTheLoop(): bool
    {
        return $this->loopMeters !== null || $this->zone !== null || $this->drawn !== null;
    }

    public function on(Lake $lake): Lake
    {
        $loopMeters = $this->loopMeters ?? $lake->loopMeters;

        return new Lake(
            $lake->id,
            $this->name ?? $lake->name,
            $loopMeters,
            $this->zone ?? $lake->zone,
            $this->text ?? $lake->text,
            $this->hasPage ?? $lake->hasPage,
            $this->spot ?? $lake->spot,
            $this->drawn?->outline($loopMeters) ?? $lake->outline,
            $this->drawn?->way($loopMeters) ?? $lake->way,
            $lake->createdAt,
            $lake->laps,
        );
    }
}
