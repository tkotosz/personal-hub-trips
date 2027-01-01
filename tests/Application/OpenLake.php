<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddLap\AddLap;
use App\Application\AddLap\Data\LapToAdd;
use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\RemoveLake;
use App\Application\SaveLake\Data\LakeToSave;
use App\Application\SaveLake\SaveLake;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Infrastructure\InMemory\InMemoryActivities;
use LogicException;
use Turnout\Pipelines;

/**
 * The lakes of a scenario as they are kept, by their names, and their laps by those of their rides. And what the owner
 * does with them in more than one feature.
 */
final readonly class OpenLake
{
    public function __construct(
        private Pipelines $pipelines,
        private LastResult $last,
        private Lakes $lakes,
        private InMemoryActivities $activities,
    ) {
    }

    /** @param string $rides their names, with commas between them; "Nothing" is one that is not there */
    public function addLap(string $rides): void
    {
        $this->last->value = $this->pipelines->run(AddLap::class, new LapToAdd(
            $this->lake()->id->asString(),
            $rides === '' ? [] : array_map(
                fn (string $name): string => $name === 'Nothing' ? 'nothing' : $this->ride($name),
                explode(', ', $rides),
            ),
        ));
    }

    public function save(LakeToSave $command): void
    {
        $this->last->value = $this->pipelines->run(SaveLake::class, $command);
    }

    public function draw(string $lake, string $file): void
    {
        $this->save(new LakeToSave($this->named($lake)->id->asString(), fileId: $file));
    }

    public function sayHowLong(string $lake, int $km, ?string $zone = null): void
    {
        $id = $this->named($lake)->id->asString();
        $this->save(new LakeToSave($id, loopMeters: 1000.0 * $km, timeZone: $zone));
    }

    public function remove(string $lake): void
    {
        $id = $this->named($lake)->id->asString();
        $this->last->value = $this->pipelines->run(RemoveLake::class, new LakeToRemove($id));
    }

    public function named(string $name): Lake
    {
        return array_find($this->lakes->all(), static fn (Lake $lake): bool => $lake->name->asString() === $name)
            ?? throw new LogicException("There is no lake $name");
    }

    /** The only one there is. */
    public function lake(): Lake
    {
        $lakes = $this->lakes->all();

        return count($lakes) === 1 ? $lakes[0] : throw new LogicException('There is more than one lake, or none');
    }

    /** The one a ride is in. */
    public function lapOf(string $ride): Lap
    {
        return array_find(
            $this->lake()->laps,
            fn (Lap $lap): bool => HubId::fromTrusted($this->ride($ride))->isIn($lap->activities),
        ) ?? throw new LogicException("$ride is in no lap");
    }

    /** Its id. */
    public function ride(string $name): string
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name === $name,
        )?->id->asString() ?? throw new LogicException("There is no activity $name");
    }

    /**
     * The laps as they are kept, the first one first: the names of their rides with a plus between them.
     *
     * @return list<string>
     */
    public function laps(): array
    {
        $names = [];
        foreach ($this->activities->activities as $activity) {
            $names[$activity->id->asString()] = $activity->name;
        }
        $laps = array_map(static fn (Lap $lap): string => ($lap->isLap ? '' : 'not ') . implode(' + ', array_map(
            static fn (HubId $id): string => $names[$id->asString()] ?? 'one that is gone',
            $lap->activities,
        )), $this->lake()->laps);
        sort($laps);

        return $laps;
    }
}
