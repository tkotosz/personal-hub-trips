<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowOnSite\Data\AdventureToPutOn;
use App\Application\ShowOnSite\Data\Checked;
use App\Application\ShowOnSite\Data\NoAnswer;
use App\Application\ShowOnSite\Data\OnSite;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\SiteCopies;
use App\Application\SlugFor;
use App\Domain\AdventureKind;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use App\Domain\SitePage;
use App\Domain\SitePages;
use Psr\Clock\ClockInterface;
use Turnout\Pipeline\BrokenPipe;

final readonly class PutOn
{
    public function __construct(
        private SitePages $pages,
        private SlugFor $slug,
        private SiteCopies $copies,
        private SettlePhotos $settle,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdventureToPutOn $command): OnSite|InvalidValue|NoSuchTrip|NoSuchTrail|BrokenPipe
    {
        $shown = $command->shown;
        $page = $command->checked->page;
        if ($shown instanceof NoAnswer) {
            // one that was on the site is changed already (`KeepSettings`): that must not look like a failure
            return $page === null ? $shown->why : new OnSite($page, isPending: true);
        }
        if ($page === null) {
            $page = $this->putOn($command->checked, $shown);
            if ($page instanceof InvalidValue) {
                return $page;
            }
            // only now: until here it could be refused
            $settled = ($this->settle)($command->checked->keptAs($page));
            if (!$settled instanceof Checked) {
                return $settled;
            }
        }
        $this->copies->publish($shown, null);

        return new OnSite($page, isPending: false);
    }

    private function putOn(Checked $checked, ShownTrip|ShownTrail|ShownLake $shown): SitePage|InvalidValue
    {
        // it may have been put on in the meantime
        $before = $this->pages->of($checked->adventure);
        $page = new SitePage(
            $checked->adventure,
            $checked->slug ?? $this->slug->of($shown),
            $checked->withNotes,
            $before->publishedAt ?? $this->clock->now(),
            $before->key ?? $this->pages->nextKey(),
            $checked->source,
        );
        if ($this->copies->isEmpty($shown, $page)) {
            return self::nothing($checked->adventure->kind);
        }

        // the address may have been given to another in the meantime
        return $this->copies->keep($page) ? $page : self::taken();
    }

    public static function nothing(AdventureKind $kind): InvalidValue
    {
        return new InvalidValue('id', 'NOTHING_TO_SHOW', match ($kind) {
            AdventureKind::Trip, AdventureKind::Trail
                => 'A day is on the site once it and its activities have been over for 24 hours, and their recordings'
                    . ' could be read: this trip has none yet.',
            AdventureKind::Lake
                => 'A lap is on the site once its rides and their days have been over for 24 hours, when none of them'
                    . ' is kept off the site: this lake has none yet.',
        });
    }

    public static function taken(): InvalidValue
    {
        return new InvalidValue('slug', 'SLUG_TAKEN', 'Another trip, trail or lake has or had this address.');
    }
}
