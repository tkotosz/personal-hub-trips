<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Name;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SiteSource;
use App\Domain\Words;
use DateTimeImmutable;

/** The list of the lakes on the owner's site in memory: for the tests. */
final class InMemorySiteLakes implements SiteLakes
{
    /** @var ?array<string, mixed> what visitors get */
    public ?array $content = null;
    private SiteLakeList $list;
    private ?SiteSource $source = null;
    private ?DateTimeImmutable $copiedAt = null;

    public function __construct()
    {
        $this->list = new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), false);
    }

    public function settings(): SiteLakeList
    {
        return $this->list;
    }

    public function save(SiteLakeList $list, callable $make): void
    {
        $this->list = $list;
        if (!$list->isOn) {
            $this->content = $this->source = null;
        }
        $this->copiedAt = null;
        $this->rebuild($make);
    }

    public function rebuild(callable $make): void
    {
        if ($this->source !== null) {
            $this->content = $make($this->source);
            $this->copiedAt = null;
        }
    }

    public function publish(SiteSource $source, callable $make, DateTimeImmutable $now): void
    {
        if ($this->list->isOn) {
            $this->content = $make($source);
            $this->source = $source;
            $this->copiedAt = $now;
        }
    }

    public function isDue(DateTimeImmutable $before): bool
    {
        return $this->list->isOn && ($this->copiedAt === null || $this->copiedAt < $before);
    }
}
