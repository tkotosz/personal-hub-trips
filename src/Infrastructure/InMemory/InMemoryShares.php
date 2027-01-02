<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\AdventureId;
use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\SharedPage;
use App\Domain\Shares;
use App\Domain\Uuid;
use App\Infrastructure\RandomAddress;
use DateTimeImmutable;

use function Safe\json_encode;

/** The shares in memory: for the tests. */
final class InMemoryShares implements Shares
{
    /** @var array<string, Share> by trip */
    private array $shares = [];
    /** @var array<string, array{page: SharedPage, state: int, at: DateTimeImmutable}> by trip */
    private array $copies = [];
    /** @var array<string, DateTimeImmutable> when each was given to be renewed, by trip */
    private array $tried = [];

    public function nextAddress(): ShareAddress
    {
        return RandomAddress::next();
    }

    public function all(): array
    {
        return $this->shares;
    }

    public function of(Uuid $trip): ?Share
    {
        return $this->shares[$trip->asString()] ?? null;
    }

    public function keep(Share $share): void
    {
        $id = $share->trip->asString();
        $this->shares[$id] = self::inState($share, ($this->shares[$id]->state ?? 0) + 1);
        unset($this->copies[$id], $this->tried[$id]);
    }

    public function end(Uuid $trip): void
    {
        unset($this->shares[$trip->asString()], $this->copies[$trip->asString()], $this->tried[$trip->asString()]);
    }

    public function publish(Share $share, SharedPage $page, DateTimeImmutable $now): void
    {
        $id = $share->trip->asString();
        $current = $this->shares[$id] ?? null;
        if ($current?->state === $share->state && $current->address->equals($share->address)) {
            $this->copies[$id] = ['page' => $page, 'state' => $share->state, 'at' => $now];
        }
    }

    /**
     * Those to be made anew.
     *
     * @return array<string, array{AdventureId, ?DateTimeImmutable, DateTimeImmutable}> by id: which one, when it was
     *     tried and since when it is shared
     */
    public function waiting(DateTimeImmutable $before): array
    {
        $waiting = [];
        foreach ($this->shares as $id => $share) {
            $copy = $this->copies[$id] ?? null;
            if ($copy === null || $copy['state'] !== $share->state || $copy['at'] < $before) {
                $waiting[$id] = [AdventureId::trip($share->trip), $this->tried[$id] ?? null, $share->sharedAt];
            }
        }

        return $waiting;
    }

    public function try(Uuid $trip, DateTimeImmutable $now): void
    {
        $this->tried[$trip->asString()] = $now;
    }

    public function contentAt(ShareAddress $address): ?string
    {
        $page = $this->pageAt($address);

        return $page === null ? null : json_encode($page->content);
    }

    public function pictureAt(ShareAddress $address, string $name): ?string
    {
        return $this->pageAt($address)->pictures[$name] ?? null;
    }

    public function clipAt(ShareAddress $address, string $name): ?string
    {
        return $this->pageAt($address)->clips[$name] ?? null;
    }

    public function fileAt(ShareAddress $address, string $name): ?string
    {
        return $this->pageAt($address)->files[$name] ?? null;
    }

    public function sightsAt(ShareAddress $address): ?string
    {
        $sights = $this->pageAt($address)?->sights;

        return $sights === null ? null : json_encode($sights);
    }

    /** What the store of the trips does when one or its plan is changed. */
    public function tripChanged(Uuid $trip): void
    {
        $share = $this->of($trip);
        if ($share !== null) {
            $this->shares[$trip->asString()] = self::inState($share, $share->state + 1);
        }
    }

    private function pageAt(ShareAddress $address): ?SharedPage
    {
        $share = array_find($this->shares, static fn (Share $share): bool => $share->address->equals($address));

        return $share === null ? null : $this->copies[$share->trip->asString()]['page'] ?? null;
    }

    private static function inState(Share $share, int $state): Share
    {
        return new Share(
            $share->trip,
            $share->address,
            $share->withPhotos,
            $share->withNotes,
            $share->sharedAt,
            $state,
        );
    }
}
