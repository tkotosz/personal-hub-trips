<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Cover;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Slug;
use App\Domain\TrailSource;
use App\Domain\Uuid;
use App\Infrastructure\RandomKey;
use DateTimeImmutable;
use RuntimeException;

use function Safe\json_encode;

/**
 * The owner's side of the tables `site_pages`, `site_slugs`, `site_pictures` and `site_sources`. `PostgresTrips`,
 * `PostgresTrails` and `PostgresLakes` move the state on with every change. Each copy also says which preview there has
 * to be (`site_previews`): `PostgresPreviews` has them made.
 */
final readonly class PostgresSitePages implements SitePages
{
    private const string COPY = 'card = :card, content = :content, position = :position';

    public function __construct(private Database $database)
    {
    }

    public function nextKey(): string
    {
        return RandomKey::next();
    }

    public function all(): array
    {
        $pages = [];
        foreach ($this->read('WHERE is_on = 1') as $page) {
            $pages[$page->adventure->asString()] = $page;
        }

        return $pages;
    }

    public function of(AdventureId $adventure): ?SitePage
    {
        return $this->read('WHERE adventure = :id AND is_on = 1', ['id' => $adventure->asString()])[0] ?? null;
    }

    public function slugOf(AdventureId $adventure): ?Slug
    {
        return $this->read('WHERE adventure = :id', ['id' => $adventure->asString()])[0]->slug ?? null;
    }

    public function sourceOf(AdventureId $adventure): ?TrailSource
    {
        return $this->read('WHERE adventure = :id', ['id' => $adventure->asString()])[0]->source ?? null;
    }

    public function isFree(Slug $slug, AdventureId $for): bool
    {
        $row = $this->database->rows(
            'SELECT adventure FROM site_slugs WHERE slug = :slug',
            ['slug' => $slug->asString()],
        )[0] ?? null;

        return $row === null || $row->textOrNull('adventure') === $for->asString();
    }

    public function keep(SitePage $page, callable $make): bool
    {
        return $this->database->atOnce(function () use ($page, $make): bool {
            $id = $page->adventure->asString();
            // whoever gives the same one to another waits here until this one is kept
            $this->database->run(
                'INSERT INTO site_slugs (slug, adventure) VALUES (:slug, :id) ON CONFLICT (slug) DO NOTHING',
                ['slug' => $page->slug->asString(), 'id' => $id],
            );
            if (!$this->isFree($page->slug, $page->adventure)) {
                return false;
            }
            $this->database->run(
                'INSERT INTO site_pages (adventure, trip, trail, lake, is_on, slug, with_notes, published_at,'
                . ' picture_key, source_name, source_url, state)'
                . ' VALUES (:id, :trip, :trail, :lake, 1, :slug, :with_notes, :published_at,'
                . ' :picture_key, :source_name, :source_url, 1)'
                . ' ON CONFLICT (adventure) DO UPDATE SET is_on = 1, slug = EXCLUDED.slug,'
                . ' with_notes = EXCLUDED.with_notes, published_at = EXCLUDED.published_at,'
                . ' picture_key = EXCLUDED.picture_key, source_name = EXCLUDED.source_name,'
                . ' source_url = EXCLUDED.source_url, state = site_pages.state + 1, copied_state = NULL,'
                . ' tried_at = NULL',
                [
                    'id' => $id,
                    'trip' => $page->adventure->kind === AdventureKind::Trip ? $id : null,
                    'trail' => $page->adventure->kind === AdventureKind::Trail ? $id : null,
                    'lake' => $page->adventure->kind === AdventureKind::Lake ? $id : null,
                    'slug' => $page->slug->asString(),
                    'with_notes' => (int) $page->withNotes,
                    'published_at' => Times::write($page->publishedAt),
                    'picture_key' => $page->key,
                    'source_name' => $page->source?->name->asString(),
                    'source_url' => $page->source?->url(),
                ],
            );
            $this->rebuild($page->adventure, $make);

            return true;
        });
    }

    public function takeOff(AdventureId $adventure): void
    {
        $this->database->atOnce(function () use ($adventure): void {
            $id = ['id' => $adventure->asString()];
            $this->database->run(
                "UPDATE site_pages SET is_on = 0, state = state + 1, picture_key = '', card = NULL, content = NULL,"
                . ' position = NULL, copied_state = NULL, copied_at = NULL, tried_at = NULL WHERE adventure = :id',
                $id,
            );
            $this->database->run('DELETE FROM site_pictures WHERE adventure = :id', $id);
            $this->database->run('DELETE FROM site_sources WHERE adventure = :id', $id);
        });
    }

    public function publish(
        SitePage $page,
        ?int $askedIn,
        SiteSource $source,
        ?PublicCopy $copy,
        DateTimeImmutable $now,
    ): void {
        $this->database->atOnce(function () use ($page, $askedIn, $source, $copy, $now): void {
            // the state moves on: a page read before no longer counts, another copy of it is not put in place
            $placed = $this->database->rows(
                'UPDATE site_pages SET ' . self::COPY . ', state = state + 1, copied_at = :now,'
                . ' copied_state = CASE WHEN state = CAST(:asked_in AS integer) THEN state + 1 END'
                . ' WHERE adventure = :id AND is_on = 1 AND state = :state RETURNING adventure',
                [
                    ...self::copy($copy),
                    'now' => Times::write($now),
                    'asked_in' => $askedIn,
                    'id' => $page->adventure->asString(),
                    'state' => $page->state,
                ],
            );
            if ($placed === []) {
                return;
            }
            $pictures = $copy->pictures ?? [];
            $this->onlyPictures($page, $pictures);
            foreach ($pictures as $name => $photo) {
                $this->database->run(
                    'INSERT INTO site_pictures (name, adventure, thumbnail, file, clip)'
                    . ' VALUES (:name, :id, :thumbnail, :file, :clip) ON CONFLICT (name) DO UPDATE'
                    . ' SET thumbnail = EXCLUDED.thumbnail, file = EXCLUDED.file, clip = EXCLUDED.clip'
                    . ' WHERE (site_pictures.thumbnail, site_pictures.file, site_pictures.clip)'
                    . ' IS DISTINCT FROM (EXCLUDED.thumbnail, EXCLUDED.file, EXCLUDED.clip)',
                    [
                        'name' => $name,
                        'id' => $page->adventure->asString(),
                        'thumbnail' => $photo->thumbnail ?? '',
                        'file' => $photo->largeFile,
                        'clip' => $photo->clipFile,
                    ],
                );
            }
            $this->onlyPreviewOf($page, $copy?->cover());
            $photos = [];
            foreach ($pictures as $photo) {
                $photos[$photo->id->asString()] = $photo;
            }
            $this->write($page->adventure, $source->with($photos));
        });
    }

    public function rebuild(AdventureId $adventure, callable $make): void
    {
        $id = ['id' => $adventure->asString()];
        // whoever puts a copy in place at the same time waits here until this change is kept, and has one that is too
        // old then; whoever puts the page on the site waits too, and reads what was changed
        $this->lock($adventure);
        $page = $this->read('WHERE adventure = :id AND is_on = 1', $id)[0] ?? null;
        $source = $page === null ? null : $this->said($adventure);
        if ($page === null || $source === null) {
            return;
        }
        $names = [];
        foreach ($this->database->rows('SELECT name FROM site_pictures WHERE adventure = :id', $id) as $picture) {
            $names[$picture->text('name')] = true;
        }
        // one that was taken away since comes back when the photos are asked again
        $copy = $make($page, $source->with(array_filter(
            $source->photos,
            static fn (Photo $photo): bool => isset($names[$page->pictureOf($photo->id)]),
        )));
        $this->database->run(
            'UPDATE site_pages SET ' . self::COPY . ' WHERE adventure = :id',
            [...self::copy($copy), ...$id],
        );
        $this->onlyPictures($page, $copy->pictures ?? []);
        $this->onlyPreviewOf($page, $copy?->cover());
    }

    public function rebuildWith(AdventureId $adventure, array $activities, callable $make): void
    {
        $this->database->atOnce(function () use ($adventure, $activities, $make): void {
            $this->lock($adventure);
            $source = $this->said($adventure);
            if ($source !== null) {
                $this->write($adventure, $source->withActivities($activities));
                $this->rebuild($adventure, $make);
            }
        });
    }

    private function lock(AdventureId $adventure): void
    {
        $this->database->rows(
            'SELECT adventure FROM site_pages WHERE adventure = :id FOR UPDATE',
            ['id' => $adventure->asString()],
        );
    }

    /** What the services said the last time; null while it is off the site, or has no copy yet. */
    private function said(AdventureId $adventure): ?SiteSource
    {
        $row = $this->database->rows(
            'SELECT source FROM site_sources WHERE adventure = :id',
            ['id' => $adventure->asString()],
        )[0] ?? null;

        return $row === null ? null : StoredSource::read($row->text('source'));
    }

    private function write(AdventureId $adventure, SiteSource $source): void
    {
        $this->database->run(
            'INSERT INTO site_sources (adventure, source) VALUES (:id, :source)'
            . ' ON CONFLICT (adventure) DO UPDATE SET source = EXCLUDED.source',
            ['id' => $adventure->asString(), 'source' => StoredSource::write($source)],
        );
    }

    /** @return array{card: ?string, content: ?string, position: ?string} */
    private static function copy(?PublicCopy $copy): array
    {
        return [
            // SQL's NULL for a lake, never the text null: every card that is there is in the list of adventures
            'card' => $copy?->card === null ? null : json_encode($copy->card),
            'content' => $copy === null ? null : json_encode($copy->content),
            'position' => $copy?->position,
        ];
    }

    /** @param array<string, Photo> $pictures the others are gone */
    private function onlyPictures(SitePage $page, array $pictures): void
    {
        $this->database->run(
            'DELETE FROM site_pictures WHERE adventure = :id'
            . ' AND name NOT IN (SELECT json_array_elements_text(CAST(:names AS json)))',
            ['id' => $page->adventure->asString(), 'names' => json_encode(array_keys($pictures))],
        );
    }

    /** One of another cover, or of another picture of it, is gone; the worker makes the one that is missing. */
    private function onlyPreviewOf(SitePage $page, ?Cover $cover): void
    {
        $id = ['id' => $page->adventure->asString()];
        if ($cover === null) {
            $this->database->run('DELETE FROM site_previews WHERE adventure = :id', $id);

            return;
        }
        $values = [...$id, 'name' => $cover->name, 'file' => $cover->file];
        $this->database->run(
            'DELETE FROM site_previews WHERE adventure = :id AND (name <> :name OR file <> :file)',
            $values,
        );
        $this->database->run(
            'INSERT INTO site_previews (name, adventure, file) VALUES (:name, :id, :file) ON CONFLICT DO NOTHING',
            $values,
        );
    }

    /**
     * @param array<string, string> $values
     * @return list<SitePage>
     */
    private function read(string $which, array $values = []): array
    {
        return array_map(static function (Row $row): SitePage {
            $id = Uuid::fromTrusted($row->text('adventure'));
            $source = $row->textOrNull('source_name');

            return new SitePage(
                match (true) {
                    $row->textOrNull('trail') !== null => AdventureId::trail($id),
                    $row->textOrNull('lake') !== null => AdventureId::lake($id),
                    default => AdventureId::trip($id),
                },
                Slug::fromTrusted($row->text('slug')),
                $row->numberOrNull('with_notes') === 1,
                Times::read($row->text('published_at')) ?? throw new RuntimeException('A page has no time'),
                $row->text('picture_key'),
                $source === null ? null : TrailSource::fromTrusted($source, $row->text('source_url')),
                $row->numberOrNull('state') ?? throw new RuntimeException('A page has no state'),
            );
        }, $this->database->rows(
            'SELECT adventure, trail, lake, slug, with_notes, picture_key, source_name, source_url, state, '
            . Times::column('published_at') . " FROM site_pages $which",
            $values,
        ));
    }
}
