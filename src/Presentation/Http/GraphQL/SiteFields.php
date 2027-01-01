<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Site;
use App\Domain\SitePage;
use App\Domain\TrailSource;

/** Where something is on the owner's site, as the schema says it. */
final readonly class SiteFields
{
    public function __construct(private Site $site)
    {
    }

    /** @return array<string, mixed> as the type `SitePage` */
    public function page(SitePage $page): array
    {
        return [
            'url' => $this->site->pageAt($page->slug),
            'slug' => $page->slug->asString(),
            'withNotes' => $page->withNotes,
            'publishedAt' => TripFields::time($page->publishedAt),
            'source' => self::source($page->source),
        ];
    }

    /** @return ?array<string, mixed> as the type `TrailSource` */
    public static function source(?TrailSource $source): ?array
    {
        return $source === null ? null : ['name' => $source->name->asString(), 'url' => $source->url()];
    }

    /** Where the list of the lakes is; null when the hub has no site. */
    public function lakes(): ?string
    {
        return $this->site->isThere() ? $this->site->lakes() : null;
    }
}
