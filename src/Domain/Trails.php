<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** The trails the owner put in. */
interface Trails
{
    /** One that was never used: for a new trail. */
    public function nextId(): Uuid;

    /** @return list<Trail> the newest first */
    public function all(): array;

    public function of(Uuid $id): ?Trail;

    public function add(Trail $trail, TrailLine $line): void;

    /**
     * Changes a trail, one change after the other: two at once would each keep what they knew of it, and the later
     * one undo the earlier. An error changes nothing.
     *
     * @template R of Trail|DomainError
     * @param callable(Trail): R $change
     * @return R|NoSuchTrail
     */
    public function change(Uuid $id, callable $change): Trail|DomainError;

    /** Null when there is no such trail. */
    public function line(Uuid $id): ?TrailLine;

    /** Gives a trail another line. */
    public function draw(Uuid $id, TrailLine $line): void;

    public function remove(Uuid $id): void;
}
