<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Component;

use App\Application\ShowLakes\Data\AskedLakes;
use App\Application\ShowLakes\Data\FoundLakes;
use App\Domain\Activities;
use App\Domain\Photos;

/** The photos the owner chose and every activity, asked for at the same time. */
final readonly class AskServices
{
    public function __construct(private Activities $activities, private Photos $photos)
    {
    }

    public function __invoke(FoundLakes $found): AskedLakes
    {
        $ids = [];
        foreach ($found->query->withPhotos ? $found->lakes : [] as $lake) {
            foreach ($lake->laps as $lap) {
                $ids = [...$ids, ...($lap->photos->photos ?? [])];
            }
        }
        // on their way while the activities are read
        $photos = $this->photos->of($ids);

        return new AskedLakes($found, $found->lakes === [] ? [] : $this->activities->all(), $photos);
    }
}
