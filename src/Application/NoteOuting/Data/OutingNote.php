<?php

declare(strict_types=1);

namespace App\Application\NoteOuting\Data;

final readonly class OutingNote
{
    /** @param string $note an empty one takes it away */
    public function __construct(public string $trail, public string $activityId, public string $note)
    {
    }
}
