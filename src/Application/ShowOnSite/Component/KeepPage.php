<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\SiteCopies;
use App\Domain\AdventureKind;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\NoSuchLake;
use App\Domain\SitePage;
use Turnout\Pipeline\DomainError;

/**
 * Puts a page on the site, or changes how it is shown. It was checked before, but the services were asked since: its
 * address may be another's by now, and a lake may have no page of its own any more.
 */
final readonly class KeepPage
{
    public function __construct(private SiteCopies $copies, private Lakes $lakes)
    {
    }

    /** @return SitePage|InvalidValue|NoSuchLake an error: nothing changed */
    public function keep(SitePage $page): SitePage|InvalidValue|NoSuchLake
    {
        $kept = match ($page->adventure->kind) {
            AdventureKind::Trip, AdventureKind::Trail => $this->orTaken($page),
            // locked, so nobody takes its page away in between
            AdventureKind::Lake => $this->lakes->change(
                $page->adventure->id,
                fn (Lake $lake): Lake|InvalidValue => $lake->hasPage
                    ? $this->orTaken($page) ?? $lake
                    : self::noPage(),
            ),
        };

        return $kept instanceof DomainError ? $kept : $page;
    }

    public static function noPage(): InvalidValue
    {
        return new InvalidValue('id', 'NO_PAGE', 'This lake has no page of its own: only the list shows its laps.');
    }

    public static function taken(): InvalidValue
    {
        return new InvalidValue('slug', 'SLUG_TAKEN', 'Another trip, trail or lake has or had this address.');
    }

    private function orTaken(SitePage $page): ?InvalidValue
    {
        return $this->copies->keep($page) ? null : self::taken();
    }
}
