<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\Plan\TripPlan;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\TripDay;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use RuntimeException;
use Turnout\Pipeline\DomainError;

/** The trips in the tables `trips`, `trip_days`, `trip_main_photos` and `trip_captions`. */
final readonly class PostgresTrips implements Trips
{
    public function __construct(private Database $database)
    {
    }

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        return $this->read('');
    }

    public function of(Uuid $id): ?Trip
    {
        return $this->read('WHERE id = :id', ['id' => $id->asString()])[0] ?? null;
    }

    public function add(Trip $trip, ?TripPlan $plan = null): void
    {
        $this->database->atOnce(function () use ($trip, $plan): void {
            $this->write($trip);
            if ($plan !== null) {
                StoredPlan::write($this->database, $trip->id, $plan);
            }
        });
    }

    /** Within a transaction: whoever changes the trip, or what is planned for it, waits here until that is over. */
    public function locked(Uuid $id): ?Trip
    {
        return $this->read('WHERE id = :id', ['id' => $id->asString()], 'FOR UPDATE')[0] ?? null;
    }

    public function change(Uuid $id, callable $change): Trip|DomainError
    {
        return $this->database->atOnce(function () use ($id, $change): Trip|DomainError {
            $trip = $this->locked($id);
            if ($trip === null) {
                return new NoSuchTrip();
            }
            $changed = $change($trip);
            if ($changed instanceof Trip) {
                $this->write($changed);
                // what guests see of it is no longer as it is
                $this->database->run(
                    'UPDATE trip_shares SET state = state + 1 WHERE trip = :id',
                    ['id' => $id->asString()],
                );
                SiteState::moveOn($this->database, $id);
                StoredPlan::follow($this->database, $id);
            }

            return $changed;
        });
    }

    public function remove(Uuid $id): void
    {
        $this->database->run('DELETE FROM trips WHERE id = :id', ['id' => $id->asString()]);
    }

    /**
     * @param array<string, string> $values
     * @return list<Trip>
     */
    private function read(string $which, array $values = [], string $lock = ''): array
    {
        $rows = $this->database->rows(
            'SELECT id, name, first_day, last_day, time_zone, text, cover, left_out, ' . Times::column('created_at')
            . " FROM trips $which ORDER BY first_day DESC, trips.created_at DESC, id DESC $lock",
            $values,
        );
        $ofTrip = $values === [] ? '' : ' WHERE trip = :id';
        $days = [];
        $sql = 'SELECT trip, day, title, note, photos, suggested_from, photo AS main_photo'
            . " FROM trip_days LEFT JOIN trip_main_photos USING (trip, day)$ofTrip ORDER BY day";
        foreach ($this->database->rows($sql, $values) as $row) {
            $days[$row->text('trip')][$row->text('day')] = self::day($row);
        }
        $captions = [];
        $sql = "SELECT trip, photo, caption FROM trip_captions$ofTrip ORDER BY photo";
        foreach ($this->database->rows($sql, $values) as $row) {
            $captions[$row->text('trip')][$row->text('photo')] = Words::fromTrusted($row->text('caption'));
        }

        return array_map(static fn (Row $row): Trip => new Trip(
            Uuid::fromTrusted($row->text('id')),
            Name::fromTrusted($row->text('name')),
            Period::fromTrusted(Day::fromTrusted($row->text('first_day')), Day::fromTrusted($row->text('last_day'))),
            TimeZone::fromTrusted($row->text('time_zone')),
            Words::fromTrusted($row->text('text')),
            Times::read($row->text('created_at')) ?? throw new RuntimeException('A trip has no time'),
            $row->textOrNull('cover') === null ? null : HubId::fromTrusted($row->text('cover')),
            $days[$row->text('id')] ?? [],
            $captions[$row->text('id')] ?? [],
            array_map(HubId::fromTrusted(...), $row->texts('left_out')),
        ), $rows);
    }

    private static function day(Row $row): TripDay
    {
        return TripDay::fromStore(
            Day::fromTrusted($row->text('day')),
            Words::fromTrusted($row->text('title')),
            Words::fromTrusted($row->text('note')),
            StoredIds::photos($row),
            StoredIds::mainPhoto($row),
        );
    }

    private function write(Trip $trip): void
    {
        $id = $trip->id->asString();
        $this->database->run(
            'INSERT INTO trips (id, name, first_day, last_day, time_zone, text, cover, left_out, created_at)'
            . ' VALUES (:id, :name, :first_day, :last_day, :time_zone, :text, :cover, :left_out, :created_at)'
            . ' ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, first_day = EXCLUDED.first_day,'
            . ' last_day = EXCLUDED.last_day, time_zone = EXCLUDED.time_zone, text = EXCLUDED.text,'
            . ' cover = EXCLUDED.cover, left_out = EXCLUDED.left_out',
            [
                'id' => $id,
                'name' => $trip->name->asString(),
                'first_day' => $trip->period->first()->asString(),
                'last_day' => $trip->period->last()->asString(),
                'time_zone' => $trip->zone->asString(),
                'text' => $trip->text->asString(),
                'cover' => $trip->cover?->asString(),
                'left_out' => StoredIds::write($trip->leftOut),
                'created_at' => Times::write($trip->createdAt),
            ],
        );
        $this->database->run('DELETE FROM trip_days WHERE trip = :trip', ['trip' => $id]);
        $this->database->run('DELETE FROM trip_main_photos WHERE trip = :trip', ['trip' => $id]);
        foreach ($trip->days as $day) {
            $this->database->run(
                'INSERT INTO trip_days (trip, day, title, note, photos, suggested_from)'
                . ' VALUES (:trip, :day, :title, :note, :photos, :suggested_from)',
                [
                    'trip' => $id,
                    'day' => $day->day->asString(),
                    'title' => $day->title->asString(),
                    'note' => $day->note->asString(),
                    'photos' => $day->photos === null ? null : StoredIds::write($day->photos->photos),
                    'suggested_from' => $day->photos?->suggestedFrom,
                ],
            );
            if ($day->mainPhoto !== null) {
                $this->database->run(
                    'INSERT INTO trip_main_photos (trip, day, photo) VALUES (:trip, :day, :photo)',
                    ['trip' => $id, 'day' => $day->day->asString(), 'photo' => $day->mainPhoto->asString()],
                );
            }
        }
        $this->database->run('DELETE FROM trip_captions WHERE trip = :trip', ['trip' => $id]);
        foreach ($trip->captions as $photo => $caption) {
            $this->database->run(
                'INSERT INTO trip_captions (trip, photo, caption) VALUES (:trip, :photo, :caption)',
                ['trip' => $id, 'photo' => $photo, 'caption' => $caption->asString()],
            );
        }
    }
}
