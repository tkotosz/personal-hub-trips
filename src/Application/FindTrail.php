<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\Trails;
use App\Domain\Uuid;
use Turnout\Pipeline\DomainError;

/** The trail an id is of, to read it or to change it. */
final readonly class FindTrail
{
    public function __construct(private Trails $trails)
    {
    }

    public function by(string $id): Trail|NoSuchTrail
    {
        $id = Uuid::from($id);

        return ($id instanceof Uuid ? $this->trails->of($id) : null) ?? new NoSuchTrail();
    }

    /**
     * @template R of Trail|DomainError
     * @param callable(Trail): R $change
     * @return R|NoSuchTrail
     */
    public function change(string $id, callable $change): Trail|DomainError
    {
        $id = Uuid::from($id);

        return $id instanceof Uuid ? $this->trails->change($id, $change) : new NoSuchTrail();
    }
}
