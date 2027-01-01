<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\ShowOnSite\Data\Checked;
use App\Application\SiteCopies;
use App\Domain\InvalidValue;
use App\Domain\SitePage;

/**
 * Of one that is on the site already: its address, whether its notes are there, and who made it are changed at once,
 * before any service is asked. Notes the owner takes away must not wait for those.
 */
final readonly class KeepSettings
{
    public function __construct(private SiteCopies $copies)
    {
    }

    public function __invoke(Checked $checked): Checked|InvalidValue
    {
        if ($checked->page === null) {
            return $checked;
        }
        $page = new SitePage(
            $checked->adventure,
            $checked->slug ?? $checked->page->slug,
            $checked->withNotes,
            $checked->page->publishedAt,
            $checked->page->key,
            $checked->source,
        );

        // the address may have been given to another in the meantime
        return $this->copies->keep($page) ? $checked->keptAs($page) : PutOn::taken();
    }
}
