<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\HubId;
use App\Domain\Name;
use App\Domain\NoSuchTrail;
use App\Domain\TimeZone;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\Trails;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use RuntimeException;
use Turnout\Pipeline\DomainError;

/** The trails in the tables `trails`, `trail_lines`, `trail_answers` and `trail_main_photos`. */
final readonly class PostgresTrails implements Trails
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

    public function of(Uuid $id): ?Trail
    {
        return $this->read('WHERE id = :id', ['id' => $id->asString()])[0] ?? null;
    }

    public function add(Trail $trail, TrailLine $line): void
    {
        $this->database->atOnce(function () use ($trail, $line): void {
            $this->write($trail);
            $this->draw($trail->id, $line);
        });
    }

    public function change(Uuid $id, callable $change): Trail|DomainError
    {
        return $this->database->atOnce(function () use ($id, $change): Trail|DomainError {
            // whoever changes it too waits here until this change is kept
            $trail = $this->read('WHERE id = :id', ['id' => $id->asString()], 'FOR UPDATE')[0] ?? null;
            if ($trail === null) {
                return new NoSuchTrail();
            }
            $changed = $change($trail);
            if ($changed instanceof Trail) {
                $this->write($changed);
                SiteState::moveOn($this->database, $id);
            }

            return $changed;
        });
    }

    public function line(Uuid $id): ?TrailLine
    {
        $row = $this->database->rows(
            'SELECT line FROM trail_lines WHERE trail = :id',
            ['id' => $id->asString()],
        )[0] ?? null;

        return $row === null ? null : StoredLine::read($row->text('line'));
    }

    public function draw(Uuid $id, TrailLine $line): void
    {
        // none for a trail that was removed in the meantime
        $this->database->run(
            'INSERT INTO trail_lines (trail, line) SELECT id, :line FROM trails WHERE id = :id'
            . ' ON CONFLICT (trail) DO UPDATE SET line = EXCLUDED.line',
            ['id' => $id->asString(), 'line' => StoredLine::write($line)],
        );
        SiteState::moveOn($this->database, $id);
    }

    public function remove(Uuid $id): void
    {
        $this->database->run('DELETE FROM trails WHERE id = :id', ['id' => $id->asString()]);
    }

    /**
     * @param array<string, string> $values
     * @return list<Trail>
     */
    private function read(string $which, array $values = [], string $lock = ''): array
    {
        $rows = $this->database->rows(
            'SELECT id, name, kind, time_zone, text, official_meters, cover, ' . Times::column('created_at')
            . " FROM trails $which ORDER BY trails.created_at DESC, id DESC $lock",
            $values,
        );
        $answers = [];
        $sql = 'SELECT trail, activity, is_part, note, photos, suggested_from, photo AS main_photo'
            . ' FROM trail_answers LEFT JOIN trail_main_photos USING (trail, activity)'
            . ($values === [] ? '' : ' WHERE trail = :id') . ' ORDER BY activity COLLATE "C"';
        foreach ($this->database->rows($sql, $values) as $row) {
            $answers[$row->text('trail')][$row->text('activity')] = TrailAnswer::fromStore(
                HubId::fromTrusted($row->text('activity')),
                $row->numberOrNull('is_part') === 1,
                Words::fromTrusted($row->text('note')),
                StoredIds::photos($row),
                StoredIds::mainPhoto($row),
            );
        }

        return array_map(static fn (Row $row): Trail => new Trail(
            Uuid::fromTrusted($row->text('id')),
            Name::fromTrusted($row->text('name')),
            TrailKind::from($row->text('kind')),
            TimeZone::fromTrusted($row->text('time_zone')),
            Words::fromTrusted($row->text('text')),
            $row->numberOrNull('official_meters'),
            Times::read($row->text('created_at')) ?? throw new RuntimeException('A trail has no time'),
            $row->textOrNull('cover') === null ? null : HubId::fromTrusted($row->text('cover')),
            $answers[$row->text('id')] ?? [],
        ), $rows);
    }

    private function write(Trail $trail): void
    {
        $id = $trail->id->asString();
        $this->database->run(
            'INSERT INTO trails (id, name, kind, time_zone, text, official_meters, cover, created_at)'
            . ' VALUES (:id, :name, :kind, :time_zone, :text, :official_meters, :cover, :created_at)'
            . ' ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, text = EXCLUDED.text,'
            . ' official_meters = EXCLUDED.official_meters, cover = EXCLUDED.cover',
            [
                'id' => $id,
                'name' => $trail->name->asString(),
                'kind' => $trail->kind->value,
                'time_zone' => $trail->zone->asString(),
                'text' => $trail->text->asString(),
                'official_meters' => $trail->officialMeters,
                'cover' => $trail->cover?->asString(),
                'created_at' => Times::write($trail->createdAt),
            ],
        );
        $this->database->run('DELETE FROM trail_answers WHERE trail = :trail', ['trail' => $id]);
        $this->database->run('DELETE FROM trail_main_photos WHERE trail = :trail', ['trail' => $id]);
        foreach ($trail->answers as $answer) {
            $this->database->run(
                'INSERT INTO trail_answers (trail, activity, is_part, note, photos, suggested_from)'
                . ' VALUES (:trail, :activity, :is_part, :note, :photos, :suggested_from)',
                [
                    'trail' => $id,
                    'activity' => $answer->activity->asString(),
                    'is_part' => $answer->isPart ? 1 : 0,
                    'note' => $answer->note->asString(),
                    'photos' => $answer->photos === null ? null : StoredIds::write($answer->photos->photos),
                    'suggested_from' => $answer->photos?->suggestedFrom,
                ],
            );
            if ($answer->mainPhoto !== null) {
                $this->database->run(
                    'INSERT INTO trail_main_photos (trail, activity, photo) VALUES (:trail, :activity, :photo)',
                    [
                        'trail' => $id,
                        'activity' => $answer->activity->asString(),
                        'photo' => $answer->mainPhoto->asString(),
                    ],
                );
            }
        }
    }
}
