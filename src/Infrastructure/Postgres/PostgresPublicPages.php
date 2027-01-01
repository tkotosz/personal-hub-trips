<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\PublicPicture;
use App\Domain\Slug;

/** What visitors read, from the tables made for them: `site_pages`, `site_slugs` and `site_pictures`, and no other. */
final readonly class PostgresPublicPages implements PublicPages
{
    public function __construct(private Database $database)
    {
    }

    public function cards(): array
    {
        return array_map(self::page(...), $this->database->rows(
            'SELECT slug, card AS json FROM site_pages WHERE is_on = 1 AND card IS NOT NULL'
            . ' ORDER BY position COLLATE "C" DESC, published_at DESC, slug',
        ));
    }

    public function cardAt(Slug $slug): ?PublicPage
    {
        return $this->at($slug, 'card', 'card IS NOT NULL');
    }

    public function contentAt(Slug $slug, bool $isTrail): ?PublicPage
    {
        return $this->at($slug, 'content', 'content IS NOT NULL AND trail IS ' . ($isTrail ? 'NOT NULL' : 'NULL'));
    }

    public function picture(string $name): ?PublicPicture
    {
        $row = $this->database->rows(
            'SELECT thumbnail, file FROM site_pictures WHERE name = :name',
            ['name' => $name],
        )[0] ?? null;

        return $row === null ? null : new PublicPicture($row->text('thumbnail'), $row->textOrNull('file'));
    }

    private function at(Slug $slug, string $column, string $where): ?PublicPage
    {
        $row = $this->database->rows(
            "SELECT site_pages.slug, $column AS json FROM site_slugs JOIN site_pages USING (adventure)"
            . " WHERE site_slugs.slug = :slug AND is_on = 1 AND $where",
            ['slug' => $slug->asString()],
        )[0] ?? null;

        return $row === null ? null : self::page($row);
    }

    private static function page(Row $row): PublicPage
    {
        return new PublicPage(Slug::fromTrusted($row->text('slug')), $row->text('json'));
    }
}
