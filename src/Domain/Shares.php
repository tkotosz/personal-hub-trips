<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The trips that are shared, each with the copy its guests see. */
interface Shares
{
    /** One that was never used: for a trip that is shared from now on. */
    public function nextAddress(): ShareAddress;

    /** @return array<string, Share> by the trip's id */
    public function all(): array;

    public function of(Uuid $trip): ?Share;

    /** Shares a trip, or shows other things of it. Guests see nothing until the next copy is published. */
    public function keep(Share $share): void;

    /** Its address and its copy are gone for good. */
    public function end(Uuid $trip): void;

    /**
     * Puts a copy in place, unless the trip or what is shown of it changed since the share was read: that copy could
     * hold what the owner has just taken away.
     */
    public function publish(Share $share, SharedPage $page, DateTimeImmutable $now): void;

    /** @return ?string the copy's content as JSON; null when nothing is shared there */
    public function contentAt(ShareAddress $address): ?string;

    /** @return ?string the file of a large picture in the copy */
    public function pictureAt(ShareAddress $address, string $name): ?string;

    /** @return ?string the file of the clip of a video in the copy */
    public function clipAt(ShareAddress $address, string $name): ?string;

    /** @return ?string the GPX file in the copy */
    public function fileAt(ShareAddress $address, string $name): ?string;

    /** @return ?string the sights of the plan in the copy with their pictures, as JSON; null when none is shown there */
    public function sightsAt(ShareAddress $address): ?string;
}
