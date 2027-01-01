<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Uuid;

/** Which state of a trip or a trail the copy on the owner's site was made of. */
final readonly class SiteState
{
    /** After a change of it, together with that change: what visitors see is no longer as it is. */
    public static function moveOn(Database $database, Uuid $adventure): void
    {
        $database->run(
            'UPDATE site_pages SET state = state + 1 WHERE adventure = :id',
            ['id' => $adventure->asString()],
        );
    }
}
