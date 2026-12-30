<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\PickedPhotos;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\TripDay;
use App\Domain\TripName;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use RuntimeException;
use Turnout\Pipeline\DomainError;

use function Safe\json_encode;

/** The trips in the tables `trips`, `trip_days` and `trip_captions`. */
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

    public function add(Trip $trip): void
    {
        $this->database->atOnce(function () use ($trip): void {
            $this->write($trip);
        });
    }

    public function change(Uuid $id, callable $change): Trip|DomainError
    {
        return $this->database->atOnce(function () use ($id, $change): Trip|DomainError {
            // whoever changes it too waits here until this change is kept
            $trip = $this->read('WHERE id = :id', ['id' => $id->asString()], 'FOR UPDATE')[0] ?? null;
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
        $sql = "SELECT trip, day, title, note, photos, suggested_from FROM trip_days$ofTrip ORDER BY day";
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
            TripName::fromTrusted($row->text('name')),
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
        $photos = null;
        if ($row->textOrNull('photos') !== null) {
            $ids = array_map(HubId::fromTrusted(...), $row->texts('photos'));
            $from = $row->numberOrNull('suggested_from');
            $photos = $from === null ? PickedPhotos::chosen($ids) : PickedPhotos::suggested($ids, $from);
        }

        return TripDay::fromStore(
            Day::fromTrusted($row->text('day')),
            Words::fromTrusted($row->text('title')),
            Words::fromTrusted($row->text('note')),
            $photos === null || $photos instanceof PickedPhotos
                ? $photos
                : throw new RuntimeException('The stored photos of a day are too many'),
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
                'left_out' => self::ids($trip->leftOut),
                'created_at' => Times::write($trip->createdAt),
            ],
        );
        $this->database->run('DELETE FROM trip_days WHERE trip = :trip', ['trip' => $id]);
        foreach ($trip->days as $day) {
            $this->database->run(
                'INSERT INTO trip_days (trip, day, title, note, photos, suggested_from)'
                . ' VALUES (:trip, :day, :title, :note, :photos, :suggested_from)',
                [
                    'trip' => $id,
                    'day' => $day->day->asString(),
                    'title' => $day->title->asString(),
                    'note' => $day->note->asString(),
                    'photos' => $day->photos === null ? null : self::ids($day->photos->photos),
                    'suggested_from' => $day->photos?->suggestedFrom,
                ],
            );
        }
        $this->database->run('DELETE FROM trip_captions WHERE trip = :trip', ['trip' => $id]);
        foreach ($trip->captions as $photo => $caption) {
            $this->database->run(
                'INSERT INTO trip_captions (trip, photo, caption) VALUES (:trip, :photo, :caption)',
                ['trip' => $id, 'photo' => $photo, 'caption' => $caption->asString()],
            );
        }
    }

    /** @param list<HubId> $ids */
    private static function ids(array $ids): string
    {
        return json_encode(array_map(static fn (HubId $id): string => $id->asString(), $ids));
    }
}
