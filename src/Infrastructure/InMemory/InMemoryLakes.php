<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\NoSuchLake;
use App\Domain\Uuid;
use App\Infrastructure\RandomUuid;
use Turnout\Pipeline\DomainError;

/** The lakes in memory: for the tests. */
final class InMemoryLakes implements Lakes
{
    /** @var array<string, Lake> by id */
    private array $lakes = [];

    public function __construct(private readonly InMemorySite $site = new InMemorySite())
    {
    }

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        $lakes = array_values($this->lakes);
        usort($lakes, static fn (Lake $a, Lake $b): int
            => [$b->loopMeters, $b->id->asString()] <=> [$a->loopMeters, $a->id->asString()]);

        return $lakes;
    }

    public function of(Uuid $id): ?Lake
    {
        return $this->lakes[$id->asString()] ?? null;
    }

    public function add(Lake $lake): void
    {
        $this->lakes[$lake->id->asString()] = $lake;
    }

    public function change(Uuid $id, callable $change): Lake|DomainError
    {
        $lake = $this->of($id);
        if ($lake === null) {
            return new NoSuchLake();
        }
        $changed = $change($lake);
        if ($changed instanceof Lake) {
            $this->add($changed);
            $this->site->changed($id);
        }

        return $changed;
    }

    public function remove(Uuid $id, ?callable $then = null): void
    {
        unset($this->lakes[$id->asString()]);
        $this->site->removed($id);
        if ($then !== null) {
            $then();
        }
    }
}
