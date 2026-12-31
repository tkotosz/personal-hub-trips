<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPage\Component;

use App\Application\OpenPublicPage\Data\PublicPageQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\Slug;

final readonly class ReadPage
{
    public function __construct(private PublicPages $pages)
    {
    }

    public function __invoke(PublicPageQuery $query): PublicPage|NoSuchPage
    {
        $slug = Slug::from($query->slug);

        return ($slug instanceof Slug ? $this->pages->contentAt($slug, $query->isTrail) : null) ?? new NoSuchPage();
    }
}
