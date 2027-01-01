<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Cover;
use App\Domain\Previews;
use DateTimeImmutable;

/** The table `site_previews`, whose rows `PostgresSitePages` puts there with each copy. */
final readonly class PostgresPreviews implements Previews
{
    public function __construct(private Database $database)
    {
    }

    public function next(DateTimeImmutable $before, DateTimeImmutable $now): ?Cover
    {
        $row = $this->database->rows(
            'UPDATE site_previews SET tried_at = :now WHERE name = (SELECT name FROM site_previews'
            . ' WHERE jpeg IS NULL AND (tried_at IS NULL OR tried_at <= :before)'
            . ' ORDER BY tried_at NULLS FIRST, name LIMIT 1) RETURNING name, file',
            ['now' => Times::write($now), 'before' => Times::write($before)],
        )[0] ?? null;

        return $row === null ? null : new Cover($row->text('name'), $row->text('file'));
    }

    public function put(Cover $cover, string $jpeg): void
    {
        $this->database->run(
            'UPDATE site_previews SET jpeg = :jpeg WHERE name = :name AND file = :file',
            ['jpeg' => base64_encode($jpeg), 'name' => $cover->name, 'file' => $cover->file],
        );
    }
}
