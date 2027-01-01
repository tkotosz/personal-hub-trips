<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\TrailLine;
use App\Domain\Trails;
use App\Domain\Uuid;
use App\Infrastructure\RandomUuid;
use Turnout\Pipeline\DomainError;

/** The trails in memory: for the tests. */
final class InMemoryTrails implements Trails
{
    /** @var array<string, Trail> by id */
    private array $trails = [];
    /** @var array<string, TrailLine> by the trail's id */
    private array $lines = [];

    public function __construct(private readonly InMemorySite $site = new InMemorySite())
    {
    }

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        $trails = array_values($this->trails);
        usort($trails, static fn (Trail $a, Trail $b): int
            => [$b->createdAt, $b->id->asString()] <=> [$a->createdAt, $a->id->asString()]);

        return $trails;
    }

    public function of(Uuid $id): ?Trail
    {
        return $this->trails[$id->asString()] ?? null;
    }

    public function add(Trail $trail, TrailLine $line): void
    {
        $this->trails[$trail->id->asString()] = $trail;
        $this->lines[$trail->id->asString()] = $line;
    }

    public function change(Uuid $id, callable $change): Trail|DomainError
    {
        $trail = $this->of($id);
        if ($trail === null) {
            return new NoSuchTrail();
        }
        $changed = $change($trail);
        if ($changed instanceof Trail) {
            $this->trails[$id->asString()] = $changed;
            $this->site->changed($id);
        }

        return $changed;
    }

    public function line(Uuid $id): ?TrailLine
    {
        return $this->lines[$id->asString()] ?? null;
    }

    public function draw(Uuid $id, TrailLine $line): void
    {
        if (isset($this->trails[$id->asString()])) {
            $this->lines[$id->asString()] = $line;
            $this->site->changed($id);
        }
    }

    public function remove(Uuid $id): void
    {
        unset($this->trails[$id->asString()], $this->lines[$id->asString()]);
        $this->site->removed($id);
    }
}
