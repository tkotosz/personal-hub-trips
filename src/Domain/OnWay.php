<?php

declare(strict_types=1);

namespace App\Domain;

/** Where along the way of an activity something was. */
final readonly class OnWay
{
    /** @param float $share of the whole way, from 0 to 1: the line of a recording is a little shorter than the way */
    public function __construct(public HubId $activity, public float $share)
    {
    }
}
