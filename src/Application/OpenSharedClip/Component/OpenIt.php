<?php

declare(strict_types=1);

namespace App\Application\OpenSharedClip\Component;

use App\Application\OpenSharedClip\Data\SharedClipQuery;
use App\Domain\ClipPart;
use App\Domain\Clips;
use App\Domain\NoSuchTrip;
use App\Domain\PastItsEnd;
use App\Domain\ShareAddress;
use App\Domain\Shares;

final readonly class OpenIt
{
    public function __construct(private Shares $shares, private Clips $clips)
    {
    }

    public function __invoke(SharedClipQuery $query): ClipPart|PastItsEnd|NoSuchTrip
    {
        $address = ShareAddress::from($query->address);
        $file = $address instanceof ShareAddress ? $this->shares->clipAt($address, $query->name) : null;

        return ($file === null ? null : $this->clips->open($file, $query->range, $query->withBytes))
            ?? new NoSuchTrip();
    }
}
