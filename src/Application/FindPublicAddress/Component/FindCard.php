<?php

declare(strict_types=1);

namespace App\Application\FindPublicAddress\Component;

use App\Application\FindPublicAddress\Data\PublicAddressQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicPage;
use App\Domain\PublicPages;
use App\Domain\Slug;

final readonly class FindCard
{
    public function __construct(private PublicPages $pages)
    {
    }

    public function __invoke(PublicAddressQuery $query): PublicPage|NoSuchPage
    {
        $slug = Slug::from($query->slug);

        return ($slug instanceof Slug ? $this->pages->cardAt($slug) : null) ?? new NoSuchPage();
    }
}
