<?php

declare(strict_types=1);

namespace App\Application\SaveLakeList\Component;

use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SiteCopies;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\Site;
use App\Domain\SiteLakeList;
use App\Domain\Words;

final readonly class KeepIt
{
    public function __construct(private Site $site, private SiteCopies $copies)
    {
    }

    public function __invoke(LakeListToSave $command): SiteLakeList|InvalidValue
    {
        if ($command->isOnSite && !$this->site->isThere()) {
            return new InvalidValue('isOnSite', 'NO_SITE', 'This hub has no public site: SITE_BASE_URL is not set.');
        }
        $title = Name::from($command->title);
        if ($title instanceof InvalidValue) {
            return new InvalidValue('title', $title->code, $title->message);
        }
        $text = Words::line($command->text ?? '', 'text');
        if ($text instanceof InvalidValue) {
            return $text;
        }
        $list = new SiteLakeList($title, $text, $command->isOnSite);
        $this->copies->keepList($list);

        return $list;
    }
}
