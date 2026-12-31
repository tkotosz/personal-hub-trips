<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;
use Turnout\Pipeline\DomainError;

/** The trip an id is of, to read it or to change it. */
final readonly class FindTrip
{
    public function __construct(private Trips $trips, private SiteCopies $site)
    {
    }

    public function by(string $id): Trip|NoSuchTrip
    {
        $id = Uuid::from($id);

        return ($id instanceof Uuid ? $this->trips->of($id) : null) ?? new NoSuchTrip();
    }

    /**
     * What the owner takes away is gone from their site with the change itself.
     *
     * @template R of Trip|DomainError
     * @param callable(Trip): R $change
     * @return R|NoSuchTrip
     */
    public function change(string $id, callable $change): Trip|DomainError
    {
        $id = Uuid::from($id);

        if (!$id instanceof Uuid) {
            return new NoSuchTrip();
        }

        return $this->trips->change($id, function (Trip $trip) use ($change): Trip|DomainError {
            $changed = $change($trip);
            if ($changed instanceof Trip) {
                $this->site->follow($changed);
            }

            return $changed;
        });
    }
}
