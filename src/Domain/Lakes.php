<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** The lakes worth riding around. */
interface Lakes
{
    /** One that was never used: for a new lake, and for a new lap. */
    public function nextId(): Uuid;

    /** @return list<Lake> the longest loop first */
    public function all(): array;

    public function of(Uuid $id): ?Lake;

    public function add(Lake $lake): void;

    /**
     * Changes a lake and its laps, one change after the other, as `Trails::change()`. An error changes nothing.
     *
     * @template R of Lake|DomainError
     * @param callable(Lake): R $change
     * @return R|NoSuchLake
     */
    public function change(Uuid $id, callable $change): Lake|DomainError;

    /** With what was said about its laps, and its page on the site. */
    public function remove(Uuid $id): void;
}
