<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Renewals;
use App\Domain\Uuid;
use DateTimeImmutable;

/** The shares in `trip_shares` and the pages in `site_pages`, in one queue. */
final readonly class PostgresRenewals implements Renewals
{
    private const string IS_DUE = '(copied_state IS DISTINCT FROM state OR copied_at < :before)';
    private const string IS_UNFINISHED = '(copied_at < :unfinishedBefore AND EXISTS'
        . ' (SELECT 1 FROM site_pictures p WHERE p.adventure = site_pages.adventure AND p.file IS NULL))';

    public function __construct(private Database $database)
    {
    }

    public function next(
        DateTimeImmutable $before,
        DateTimeImmutable $unfinishedBefore,
        DateTimeImmutable $now,
    ): ?AdventureId {
        $row = $this->database->rows(
            "SELECT id, kind FROM (SELECT trip AS id, 'TRIP' AS kind, tried_at, shared_at AS since FROM trip_shares"
            . ' WHERE ' . self::IS_DUE
            . " UNION ALL SELECT adventure, CASE WHEN trip IS NOT NULL THEN 'TRIP' WHEN trail IS NOT NULL THEN 'TRAIL'"
            . " ELSE 'LAKE' END, tried_at, published_at"
            . ' FROM site_pages WHERE is_on = 1 AND (' . self::IS_DUE . ' OR ' . self::IS_UNFINISHED . ')'
            . ') AS waiting ORDER BY tried_at NULLS FIRST, since LIMIT 1',
            ['before' => Times::write($before), 'unfinishedBefore' => Times::write($unfinishedBefore)],
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        $id = Uuid::fromTrusted($row->text('id'));
        $tried = ['now' => Times::write($now), 'id' => $id->asString()];
        // one that is shared and on the site has both of its copies made
        $this->database->run('UPDATE trip_shares SET tried_at = :now WHERE trip = :id', $tried);
        $this->database->run('UPDATE site_pages SET tried_at = :now WHERE adventure = :id', $tried);

        return AdventureId::ofKind(AdventureKind::from($row->text('kind')), $id);
    }
}
