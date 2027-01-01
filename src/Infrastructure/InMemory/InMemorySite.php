<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\Cover;
use App\Domain\Photo;
use App\Domain\Plan\PublicPlan;
use App\Domain\Previews;
use App\Domain\PublicCopy;
use App\Domain\PublicLakeList;
use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\PublicPicture;
use App\Domain\SitePage;
use App\Domain\SitePages;
use App\Domain\SiteSource;
use App\Domain\Slug;
use App\Domain\TrailSource;
use App\Domain\Uuid;
use App\Infrastructure\RandomKey;
use DateTimeImmutable;

use function Safe\json_encode;

/** What is on the owner's site in memory, for the owner and for visitors: for the tests. */
final class InMemorySite implements SitePages, PublicPages, Previews
{
    /** @var array<string, ?PublicPlan> by the id of the trip, kept by the store of the trips */
    public array $plans = [];
    /** @var array<string, SitePage> by the id of the trip or the trail, those taken off too */
    private array $pages = [];
    /** @var array<string, true> by the same id */
    private array $on = [];
    /** @var array<string, ?string> the id each slug leads to; null when that one was removed */
    private array $slugs = [];
    /** @var array<string, array{copy: ?PublicCopy, source: SiteSource, state: ?int, at: DateTimeImmutable}> by id */
    private array $copies = [];
    /** @var array<string, PublicPicture> by name */
    private array $pictures = [];
    /** @var array<string, array{of: string, cover: Cover, jpeg: ?string, tried: ?DateTimeImmutable}> by name */
    private array $previews = [];
    /** @var array<string, DateTimeImmutable> when each was given to be made anew, by id */
    private array $tried = [];

    public function __construct(private readonly InMemorySiteLakes $lakes = new InMemorySiteLakes())
    {
    }

    public function nextKey(): string
    {
        return RandomKey::next();
    }

    public function all(): array
    {
        return array_intersect_key($this->pages, $this->on);
    }

    public function of(AdventureId $adventure): ?SitePage
    {
        return $this->all()[$adventure->asString()] ?? null;
    }

    public function slugOf(AdventureId $adventure): ?Slug
    {
        return ($this->pages[$adventure->asString()] ?? null)?->slug;
    }

    public function sourceOf(AdventureId $adventure): ?TrailSource
    {
        return ($this->pages[$adventure->asString()] ?? null)?->source;
    }

    public function isFree(Slug $slug, AdventureId $for): bool
    {
        return !array_key_exists($slug->asString(), $this->slugs)
            || $this->slugs[$slug->asString()] === $for->asString();
    }

    public function keep(SitePage $page, callable $make): bool
    {
        if (!$this->isFree($page->slug, $page->adventure)) {
            return false;
        }
        $id = $page->adventure->asString();
        $this->slugs[$page->slug->asString()] = $id;
        $this->pages[$id] = self::inState($page, ($this->pages[$id]->state ?? 0) + 1);
        $this->on[$id] = true;
        unset($this->tried[$id]);
        if (isset($this->copies[$id])) {
            $this->copies[$id]['state'] = null;
        }
        $this->rebuild($page->adventure, $make);

        return true;
    }

    public function takeOff(AdventureId $adventure): void
    {
        $id = $adventure->asString();
        $this->only($id, null);
        unset($this->on[$id], $this->copies[$id], $this->tried[$id]);
        $this->changed($adventure->id);
    }

    public function publish(
        SitePage $page,
        ?int $askedIn,
        SiteSource $source,
        ?PublicCopy $copy,
        DateTimeImmutable $now,
    ): void {
        $id = $page->adventure->asString();
        if ($this->of($page->adventure)?->state !== $page->state) {
            return;
        }
        $this->only($id, $copy);
        $photos = [];
        foreach ($copy->pictures ?? [] as $name => $photo) {
            $this->pictures[$name] = new PublicPicture(
                $photo->thumbnail ?? '',
                $photo->largeFile,
                $photo->clipFile,
            );
            $photos[$photo->id->asString()] = $photo->placedAt($photo->position);
        }
        $this->pages[$id] = self::inState($page, $page->state + 1);
        $this->copies[$id] = [
            'copy' => $copy,
            'source' => $source->with($photos),
            'state' => $askedIn === $page->state ? $page->state + 1 : null,
            'at' => $now,
        ];
    }

    public function rebuild(AdventureId $adventure, callable $make): void
    {
        $id = $adventure->asString();
        $page = $this->of($adventure);
        $source = $this->copies[$id]['source'] ?? null;
        if ($page === null || $source === null) {
            return;
        }
        $copy = $make($page, $source->with(array_filter(
            $source->photos,
            fn (Photo $photo): bool => isset($this->pictures[$page->pictureOf($photo->id)]),
        )));
        $this->only($id, $copy);
        $this->copies[$id]['copy'] = $copy;
    }

    public function rebuildWith(AdventureId $adventure, array $activities, callable $make): void
    {
        $id = $adventure->asString();
        if (isset($this->copies[$id])) {
            $this->copies[$id]['source'] = $this->copies[$id]['source']->withActivities($activities);
            $this->rebuild($adventure, $make);
        }
    }

    public function cards(): array
    {
        $copies = [];
        foreach ($this->all() as $id => $page) {
            $copy = $this->copies[$id]['copy'] ?? null;
            if ($copy?->card !== null) {
                $card = new PublicPage($page->slug, json_encode($copy->card));
                $copies[] = [$copy->position, $page->publishedAt, $card];
            }
        }
        usort($copies, static fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

        return array_column($copies, 2);
    }

    public function plans(DateTimeImmutable $now): array
    {
        $plans = array_values(array_filter(
            $this->plans,
            static fn (?PublicPlan $plan): bool => $plan !== null && $plan->beginsAt > $now,
        ));
        usort($plans, static fn (PublicPlan $a, PublicPlan $b): int
            => [$a->beginsAt, $a->name] <=> [$b->beginsAt, $b->name]);

        return $plans;
    }

    public function cardAt(Slug $slug): ?PublicPage
    {
        [$page, $copy] = $this->at($slug);

        return $page === null || $copy === null
            ? null
            : new PublicPage($page->slug, json_encode($copy->card ?? $copy->content));
    }

    public function contentAt(Slug $slug, AdventureKind $kind): ?PublicPage
    {
        [$page, $copy] = $this->at($slug);

        return $page === null || $copy === null || $page->adventure->kind !== $kind
            ? null
            : $this->content($page, $copy);
    }

    public function lakes(): ?PublicLakeList
    {
        return $this->lakes->content === null ? null : new PublicLakeList(
            json_encode($this->lakes->content),
            array_map(static fn (PublicPage $page): Slug => $page->slug, $this->pagesOfLakes()),
        );
    }

    public function lakePages(): array
    {
        return array_values($this->pagesOfLakes());
    }

    public function picture(string $name): ?PublicPicture
    {
        return $this->pictures[$name] ?? null;
    }

    public function preview(string $name): ?string
    {
        return $this->previews[$name]['jpeg'] ?? null;
    }

    public function next(DateTimeImmutable $before, DateTimeImmutable $now): ?Cover
    {
        $waiting = array_filter($this->previews, static fn (array $preview): bool
            => $preview['jpeg'] === null && ($preview['tried'] === null || $preview['tried'] <= $before));
        // null, never tried, is before every time
        uasort($waiting, static fn (array $a, array $b): int => $a['tried'] <=> $b['tried']);
        $name = array_key_first($waiting);
        if ($name === null) {
            return null;
        }
        $this->previews[$name] = [...$waiting[$name], 'tried' => $now];

        return $waiting[$name]['cover'];
    }

    public function put(Cover $cover, string $jpeg): void
    {
        if (($this->previews[$cover->name]['cover']->file ?? null) === $cover->file) {
            $this->previews[$cover->name]['jpeg'] = $jpeg;
        }
    }

    /** What the stores of the trips and the trails do when one is changed. */
    public function changed(Uuid $adventure): void
    {
        $page = $this->pages[$adventure->asString()] ?? null;
        if ($page !== null) {
            $this->pages[$adventure->asString()] = self::inState($page, $page->state + 1);
        }
    }

    /** What they do when one is removed. */
    public function removed(Uuid $adventure): void
    {
        $id = $adventure->asString();
        $this->only($id, null);
        unset($this->pages[$id], $this->on[$id], $this->copies[$id], $this->tried[$id]);
        $this->slugs = array_map(static fn (?string $to): ?string => $to === $id ? null : $to, $this->slugs);
    }

    /**
     * Those to be made anew.
     *
     * @return array<string, array{AdventureId, ?DateTimeImmutable, DateTimeImmutable}> by id: which one, when it was
     *     tried and since when it is on the site
     */
    public function waiting(DateTimeImmutable $before, DateTimeImmutable $unfinishedBefore): array
    {
        $waiting = [];
        foreach ($this->all() as $id => $page) {
            $copy = $this->copies[$id] ?? null;
            $isUnfinished = array_any(
                $copy['copy']->pictures ?? [],
                static fn (Photo $photo): bool => $photo->largeFile === null,
            );
            if (
                $copy === null
                || $copy['state'] !== $page->state
                || $copy['at'] < ($isUnfinished ? $unfinishedBefore : $before)
            ) {
                $waiting[$id] = [$page->adventure, $this->tried[$id] ?? null, $page->publishedAt];
            }
        }

        return $waiting;
    }

    public function try(Uuid $adventure, DateTimeImmutable $now): void
    {
        $this->tried[$adventure->asString()] = $now;
    }

    /** @return array<string, PublicPage> by the lake's id */
    private function pagesOfLakes(): array
    {
        $pages = array_filter(
            $this->all(),
            static fn (SitePage $page): bool => $page->adventure->kind === AdventureKind::Lake,
        );
        uasort($pages, static fn (SitePage $a, SitePage $b): int
            => [$a->publishedAt, $a->slug->asString()] <=> [$b->publishedAt, $b->slug->asString()]);
        $read = [];
        foreach ($pages as $id => $page) {
            $copy = $this->copies[$id]['copy'] ?? null;
            if ($copy !== null) {
                $read[$id] = $this->content($page, $copy);
            }
        }

        return $read;
    }

    private function content(SitePage $page, PublicCopy $copy): PublicPage
    {
        return new PublicPage(
            $page->slug,
            json_encode($copy->content),
            $copy->cover !== null && $this->preview($copy->cover) !== null ? $copy->cover : null,
        );
    }

    /** @return array{?SitePage, ?PublicCopy} */
    private function at(Slug $slug): array
    {
        $id = $this->slugs[$slug->asString()] ?? '';

        return [$this->all()[$id] ?? null, $this->copies[$id]['copy'] ?? null];
    }

    /** The pictures of that page that are not in this copy are gone, and a preview that is not of its cover. */
    private function only(string $id, ?PublicCopy $copy): void
    {
        $had = $this->copies[$id]['copy'] ?? null;
        $this->pictures = array_diff_key($this->pictures, array_diff_key($had->pictures ?? [], $copy->pictures ?? []));
        $cover = $copy?->cover();
        $this->previews = array_filter(
            $this->previews,
            static fn (array $preview): bool => $preview['of'] !== $id
                || ($preview['cover']->name === $cover?->name && $preview['cover']->file === $cover->file),
        );
        if ($cover !== null) {
            $this->previews[$cover->name] ??= ['of' => $id, 'cover' => $cover, 'jpeg' => null, 'tried' => null];
        }
    }

    private static function inState(SitePage $page, int $state): SitePage
    {
        return new SitePage(
            $page->adventure,
            $page->slug,
            $page->withNotes,
            $page->publishedAt,
            $page->key,
            $page->source,
            $state,
        );
    }
}
