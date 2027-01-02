<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Share;
use App\Domain\ShareAddress;
use App\Domain\SharedPage;
use App\Domain\Shares;
use App\Domain\Uuid;
use App\Infrastructure\RandomAddress;
use DateTimeImmutable;
use RuntimeException;

use function Safe\json_encode;

/** The shares in the table `trip_shares`. `PostgresTrips` and `PostgresTripPlans` move the state on with every change. */
final readonly class PostgresShares implements Shares
{
    public function __construct(private Database $database)
    {
    }

    public function nextAddress(): ShareAddress
    {
        return RandomAddress::next();
    }

    public function all(): array
    {
        $shares = [];
        foreach ($this->read('') as $share) {
            $shares[$share->trip->asString()] = $share;
        }

        return $shares;
    }

    public function of(Uuid $trip): ?Share
    {
        return $this->read('WHERE trip = :trip', ['trip' => $trip->asString()])[0] ?? null;
    }

    public function keep(Share $share): void
    {
        $this->database->run(
            'INSERT INTO trip_shares (trip, address, with_photos, with_notes, shared_at, state)'
            . ' VALUES (:trip, :address, :with_photos, :with_notes, :shared_at, 1)'
            . ' ON CONFLICT (trip) DO UPDATE SET address = EXCLUDED.address, with_photos = EXCLUDED.with_photos,'
            . ' with_notes = EXCLUDED.with_notes, shared_at = EXCLUDED.shared_at, state = trip_shares.state + 1,'
            . ' content = NULL, pictures = NULL, clips = NULL, files = NULL, sights = NULL,'
            . ' copied_state = NULL, copied_at = NULL, tried_at = NULL',
            [
                'trip' => $share->trip->asString(),
                'address' => $share->address->asString(),
                'with_photos' => (int) $share->withPhotos,
                'with_notes' => (int) $share->withNotes,
                'shared_at' => Times::write($share->sharedAt),
            ],
        );
    }

    public function end(Uuid $trip): void
    {
        $this->database->run('DELETE FROM trip_shares WHERE trip = :trip', ['trip' => $trip->asString()]);
    }

    public function publish(Share $share, SharedPage $page, DateTimeImmutable $now): void
    {
        $this->database->run(
            'UPDATE trip_shares SET content = :content, pictures = :pictures, clips = :clips, files = :files,'
            . ' sights = :sights, copied_state = state, copied_at = :now'
            . ' WHERE trip = :trip AND address = :address AND state = :state',
            [
                'content' => json_encode($page->content),
                'pictures' => json_encode((object) $page->pictures),
                'clips' => json_encode((object) $page->clips),
                'files' => json_encode((object) $page->files),
                'sights' => $page->sights === null ? null : json_encode($page->sights),
                'now' => Times::write($now),
                'trip' => $share->trip->asString(),
                'address' => $share->address->asString(),
                'state' => $share->state,
            ],
        );
    }

    public function contentAt(ShareAddress $address): ?string
    {
        return $this->rowAt('content', $address)?->textOrNull('content');
    }

    public function pictureAt(ShareAddress $address, string $name): ?string
    {
        return $this->namedIn('pictures', $address, $name);
    }

    public function clipAt(ShareAddress $address, string $name): ?string
    {
        return $this->namedIn('clips', $address, $name);
    }

    public function fileAt(ShareAddress $address, string $name): ?string
    {
        return $this->namedIn('files', $address, $name);
    }

    public function sightsAt(ShareAddress $address): ?string
    {
        return $this->rowAt('sights', $address)?->textOrNull('sights');
    }

    private function namedIn(string $column, ShareAddress $address, string $name): ?string
    {
        $row = $this->rowAt($column, $address);
        $file = $row?->textOrNull($column) === null ? null : $row->byName($column)[$name] ?? null;

        return is_string($file) ? $file : null;
    }

    private function rowAt(string $column, ShareAddress $address): ?Row
    {
        return $this->database->rows(
            "SELECT $column FROM trip_shares WHERE address = :address",
            ['address' => $address->asString()],
        )[0] ?? null;
    }

    /**
     * @param array<string, string|null> $values
     * @return list<Share>
     */
    private function read(string $which, array $values = []): array
    {
        return array_map(static fn (Row $row): Share => new Share(
            Uuid::fromTrusted($row->text('trip')),
            ShareAddress::fromTrusted($row->text('address')),
            $row->numberOrNull('with_photos') === 1,
            $row->numberOrNull('with_notes') === 1,
            Times::read($row->text('shared_at')) ?? throw new RuntimeException('A share has no time'),
            $row->numberOrNull('state') ?? throw new RuntimeException('A share has no state'),
        ), $this->database->rows(
            'SELECT trip, address, with_photos, with_notes, state, ' . Times::column('shared_at')
            . " FROM trip_shares $which",
            $values,
        ));
    }
}
