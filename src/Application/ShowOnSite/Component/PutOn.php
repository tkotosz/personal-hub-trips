<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\ShowOnSite\Data\AdventureToPutOn;
use App\Application\SiteCopies;
use App\Application\SlugFor;
use App\Domain\InvalidValue;
use App\Domain\SitePage;
use App\Domain\SitePages;
use Psr\Clock\ClockInterface;

final readonly class PutOn
{
    public function __construct(
        private SitePages $pages,
        private SlugFor $slug,
        private SiteCopies $copies,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventureToPutOn $command): SitePage|InvalidValue
    {
        $id = $command->checked->adventure;
        $before = $this->pages->of($id);
        $page = new SitePage(
            $id,
            $command->checked->slug ?? $this->slug->of($command->shown),
            $command->checked->withNotes,
            $before->publishedAt ?? $this->clock->now(),
            $before->key ?? $this->pages->nextKey(),
            $command->checked->source,
        );
        if ($this->copies->isEmpty($command->shown, $page)) {
            return self::nothing();
        }
        // the address may have been given to another in the meantime
        if (!$this->pages->keep($page)) {
            return self::taken();
        }
        $this->copies->publish($command->shown, null);

        return $page;
    }

    public static function nothing(): InvalidValue
    {
        return new InvalidValue(
            'id',
            'NOTHING_TO_SHOW',
            'A day is on the site once it and its activities have been over for 24 hours: this trip has none yet.',
        );
    }

    public static function taken(): InvalidValue
    {
        return new InvalidValue('slug', 'SLUG_TAKEN', 'Another trip or trail has or had this address.');
    }
}
