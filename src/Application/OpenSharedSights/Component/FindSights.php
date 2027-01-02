<?php

declare(strict_types=1);

namespace App\Application\OpenSharedSights\Component;

use App\Application\OpenSharedSights\Data\SharedSights;
use App\Application\OpenSharedSights\Data\SharedSightsQuery;
use App\Domain\NoSuchTrip;
use App\Domain\ShareAddress;
use App\Domain\Shares;

final readonly class FindSights
{
    public function __construct(private Shares $shares)
    {
    }

    public function __invoke(SharedSightsQuery $query): SharedSights|NoSuchTrip
    {
        $address = ShareAddress::from($query->address);
        $sights = $address instanceof ShareAddress ? $this->shares->sightsAt($address) : null;

        return $sights === null ? new NoSuchTrip() : new SharedSights($sights);
    }
}
