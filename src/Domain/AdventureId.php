<?php

declare(strict_types=1);

namespace App\Domain;

/** Which trip, which trail or which lake. */
final readonly class AdventureId
{
    private function __construct(public Uuid $id, public AdventureKind $kind)
    {
    }

    public static function of(Trip|Trail|Lake $adventure): self
    {
        return new self($adventure->id, match (true) {
            $adventure instanceof Trip => AdventureKind::Trip,
            $adventure instanceof Trail => AdventureKind::Trail,
            $adventure instanceof Lake => AdventureKind::Lake,
        });
    }

    public static function ofKind(AdventureKind $kind, Uuid $id): self
    {
        return new self($id, $kind);
    }

    public static function trip(Uuid $id): self
    {
        return new self($id, AdventureKind::Trip);
    }

    public static function trail(Uuid $id): self
    {
        return new self($id, AdventureKind::Trail);
    }

    public static function lake(Uuid $id): self
    {
        return new self($id, AdventureKind::Lake);
    }

    public function asString(): string
    {
        return $this->id->asString();
    }
}
