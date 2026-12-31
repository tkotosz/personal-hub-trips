<?php

declare(strict_types=1);

namespace App\Application\CreateTrail\Component;

use App\Application\CreateTrail\Data\TrailToCreate;
use App\Application\ReadLine;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\TimeZone;
use App\Domain\Trail;
use App\Domain\Trails;
use App\Domain\Words;
use Psr\Clock\ClockInterface;

final readonly class MakeTrail
{
    public function __construct(private Trails $trails, private ReadLine $read, private ClockInterface $clock)
    {
    }

    public function __invoke(TrailToCreate $command): Trail|InvalidValue
    {
        $name = Name::from($command->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $zone = TimeZone::from($command->timeZone);
        if ($zone instanceof InvalidValue) {
            return $zone;
        }
        $line = $this->read->of($command->fileId);
        if ($line instanceof InvalidValue) {
            return $line;
        }
        $trail = new Trail(
            $this->trails->nextId(),
            $name,
            $command->kind,
            $zone,
            Words::none(),
            null,
            $this->clock->now(),
        );
        $this->trails->add($trail, $line);

        return $trail;
    }
}
