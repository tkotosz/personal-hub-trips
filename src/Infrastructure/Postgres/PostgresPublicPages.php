<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\AdventureKind;
use App\Domain\Plan\PublicPlan;
use App\Domain\PublicLakeList;
use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\PublicPicture;
use App\Domain\Slug;
use DateTimeImmutable;
use RuntimeException;

use function Safe\base64_decode;

/**
 * What visitors read, from the tables made for them: `site_pages`, `site_slugs`, `site_pictures`, `site_previews`,
 * `site_plans` and `site_lakes`, and no other.
 */
final readonly class PostgresPublicPages implements PublicPages
{
    private const string CONTENT = 'content AS json, (SELECT name FROM site_previews'
        . ' WHERE site_previews.adventure = site_pages.adventure AND jpeg IS NOT NULL) AS preview';
    /** One that is on can have nothing to show: nobody can open it then. */
    private const string LAKE_PAGES = 'FROM site_pages WHERE lake IS NOT NULL AND is_on = 1 AND content IS NOT NULL';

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

    public function plans(DateTimeImmutable $now): array
    {
        return array_map(static fn (Row $row): PublicPlan => new PublicPlan(
            $row->text('name'),
            $row->textOrNull('summary'),
            $row->text('month'),
            $row->number('distance_meters'),
            Times::read($row->text('begins_at')) ?? throw new RuntimeException('A plan on the site has no beginning'),
        ), $this->database->rows(
            'SELECT name, summary, month, distance_meters, ' . Times::column('begins_at')
            . ' FROM site_plans WHERE site_plans.begins_at > :now ORDER BY site_plans.begins_at, name',
            ['now' => Times::write($now)],
        ));
    }

    public function cardAt(Slug $slug): ?PublicPage
    {
        return $this->at($slug, 'COALESCE(card, content) AS json', 'COALESCE(card, content) IS NOT NULL');
    }

    public function contentAt(Slug $slug, AdventureKind $kind): ?PublicPage
    {
        return $this->at(
            $slug,
            self::CONTENT,
            'content IS NOT NULL AND ' . match ($kind) {
                AdventureKind::Trip => 'trip',
                AdventureKind::Trail => 'trail',
                AdventureKind::Lake => 'lake',
            } . ' IS NOT NULL',
        );
    }

    public function lakes(): ?PublicLakeList
    {
        $list = $this->database->rows(
            'SELECT content FROM site_lakes WHERE is_on = 1 AND content IS NOT NULL',
        )[0] ?? null;
        if ($list === null) {
            return null;
        }
        $pages = [];
        foreach ($this->database->rows('SELECT lake, slug ' . self::LAKE_PAGES) as $page) {
            $pages[$page->text('lake')] = Slug::fromTrusted($page->text('slug'));
        }

        return new PublicLakeList($list->text('content'), $pages);
    }

    public function lakePages(): array
    {
        return array_map(self::page(...), $this->database->rows(
            'SELECT slug, ' . self::CONTENT . ' ' . self::LAKE_PAGES . ' ORDER BY published_at, slug',
        ));
    }

    public function picture(string $name): ?PublicPicture
    {
        $row = $this->database->rows(
            'SELECT thumbnail, file, clip FROM site_pictures WHERE name = :name',
            ['name' => $name],
        )[0] ?? null;

        return $row === null
            ? null
            : new PublicPicture($row->text('thumbnail'), $row->textOrNull('file'), $row->textOrNull('clip'));
    }

    public function preview(string $name): ?string
    {
        $jpeg = ($this->database->rows(
            'SELECT jpeg FROM site_previews WHERE name = :name',
            ['name' => $name],
        )[0] ?? null)?->textOrNull('jpeg');

        return $jpeg === null ? null : base64_decode($jpeg, true);
    }

    private function at(Slug $slug, string $columns, string $where): ?PublicPage
    {
        $row = $this->database->rows(
            "SELECT site_pages.slug, $columns FROM site_slugs JOIN site_pages USING (adventure)"
            . " WHERE site_slugs.slug = :slug AND is_on = 1 AND $where",
            ['slug' => $slug->asString()],
        )[0] ?? null;

        return $row === null ? null : self::page($row);
    }

    private static function page(Row $row): PublicPage
    {
        return new PublicPage(
            Slug::fromTrusted($row->text('slug')),
            $row->text('json'),
            $row->textOrNull('preview'),
        );
    }
}
