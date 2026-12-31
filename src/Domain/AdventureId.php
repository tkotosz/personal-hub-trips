<?php

declare(strict_types=1);

namespace App\Domain;

/** Which trip or which trail. */
final readonly class AdventureId
{
    private function __construct(public Uuid $id, public bool $isTrail)
    {
    }

    public static function of(Trip|Trail $adventure): self
    {
        return new self($adventure->id, $adventure instanceof Trail);
    }

    public static function trip(Uuid $id): self
    {
        return new self($id, false);
    }

    public static function trail(Uuid $id): self
    {
        return new self($id, true);
    }

    public function asString(): string
    {
        return $this->id->asString();
    }
}
