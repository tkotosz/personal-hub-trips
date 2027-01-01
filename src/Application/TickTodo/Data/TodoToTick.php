<?php

declare(strict_types=1);

namespace App\Application\TickTodo\Data;

final readonly class TodoToTick
{
    public function __construct(public string $trip, public string $todo, public bool $isDone)
    {
    }
}
