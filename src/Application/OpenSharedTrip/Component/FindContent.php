<?php

declare(strict_types=1);

namespace App\Application\OpenSharedTrip\Component;

use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Domain\NoSuchTrip;
use App\Domain\ShareAddress;
use App\Domain\Shares;

final readonly class FindContent
{
    public function __construct(private Shares $shares)
    {
    }

    public function __invoke(SharedTripQuery $query): SharedContent|NoSuchTrip
    {
        $address = ShareAddress::from($query->address);
        $content = $address instanceof ShareAddress ? $this->shares->contentAt($address) : null;

        return $content === null ? new NoSuchTrip() : new SharedContent($content);
    }
}
