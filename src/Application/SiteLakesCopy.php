<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\SiteLakeList;
use App\Domain\SiteSource;
use DateTimeImmutable;

/**
 * What visitors of the owner's site get of the list of the lakes. Every field is named here and in `SiteLakeParts`. The
 * id of a lake is the one thing that is not for them: where its page is, is looked up with it when the list is read.
 */
final readonly class SiteLakesCopy
{
    /**
     * @param list<Lake> $lakes the longest loop first
     * @return ?array<string, mixed> null without a lake
     */
    public static function of(
        SiteLakeList $list,
        array $lakes,
        SiteSource $source,
        LapFinder $finder,
        DateTimeImmutable $now,
    ): ?array {
        return $lakes === [] ? null : [
            'title' => $list->title->asString(),
            'text' => $list->text->orNull(),
            'lakes' => array_map(static fn (Lake $lake): array => [
                'id' => $lake->id->asString(),
                'name' => $lake->name->asString(),
                ...SiteLakeParts::drawing($lake, SiteLakeParts::seen($lake, $source, $finder, $now)),
            ], $lakes),
        ];
    }
}
