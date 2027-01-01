<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\Name;
use App\Domain\NoSuchLake;
use App\Domain\TimeZone;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use RuntimeException;
use Turnout\Pipeline\DomainError;

use function Safe\json_encode;

/** The lakes in the tables `lakes` and `lake_laps`. */
final readonly class PostgresLakes implements Lakes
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

    public function of(Uuid $id): ?Lake
    {
        return $this->read('WHERE id = :id', ['id' => $id->asString()])[0] ?? null;
    }

    public function add(Lake $lake): void
    {
        $this->database->atOnce(fn () => $this->write($lake));
    }

    public function change(Uuid $id, callable $change): Lake|DomainError
    {
        return $this->database->atOnce(function () use ($id, $change): Lake|DomainError {
            // whoever changes it too waits here until this change is kept
            $lake = $this->read('WHERE id = :id', ['id' => $id->asString()], 'FOR UPDATE')[0] ?? null;
            if ($lake === null) {
                return new NoSuchLake();
            }
            $changed = $change($lake);
            if ($changed instanceof Lake) {
                $this->write($changed);
                SiteState::moveOn($this->database, $id);
            }

            return $changed;
        });
    }

    public function remove(Uuid $id, ?callable $then = null): void
    {
        $this->database->atOnce(function () use ($id, $then): void {
            $this->database->run('DELETE FROM lakes WHERE id = :id', ['id' => $id->asString()]);
            if ($then !== null) {
                $then();
            }
        });
    }

    /**
     * @param array<string, string> $values
     * @return list<Lake>
     */
    private function read(string $which, array $values = [], string $lock = ''): array
    {
        $rows = $this->database->rows(
            'SELECT id, name, loop_meters, time_zone, text, has_page, spot, outline, way, '
            . Times::column('created_at') . " FROM lakes $which ORDER BY loop_meters DESC, id DESC $lock",
            $values,
        );
        $laps = [];
        $sql = 'SELECT id, lake, activities, is_lap, is_by_hand, is_part, title, not_fastest, photos FROM lake_laps'
            . ($values === [] ? '' : ' WHERE lake = :id') . ' ORDER BY id';
        foreach ($this->database->rows($sql, $values) as $row) {
            $laps[$row->text('lake')][] = new Lap(
                Uuid::fromTrusted($row->text('id')),
                array_map(HubId::fromTrusted(...), $row->texts('activities')),
                $row->number('is_lap') === 1,
                $row->number('is_by_hand') === 1,
                $row->number('is_part') === 1,
                Words::fromTrusted($row->text('title')),
                Words::fromTrusted($row->textOrNull('not_fastest') ?? ''),
                StoredIds::photos($row),
            );
        }

        return array_map(static fn (Row $row): Lake => new Lake(
            Uuid::fromTrusted($row->text('id')),
            Name::fromTrusted($row->text('name')),
            $row->number('loop_meters'),
            TimeZone::fromTrusted($row->text('time_zone')),
            Words::fromTrusted($row->text('text')),
            $row->number('has_page') === 1,
            $row->textOrNull('spot') === null ? null : HubId::fromTrusted($row->text('spot')),
            $row->texts('outline'),
            $row->texts('way'),
            Times::read($row->text('created_at')) ?? throw new RuntimeException('A lake has no time'),
            $laps[$row->text('id')] ?? [],
        ), $rows);
    }

    private function write(Lake $lake): void
    {
        $id = $lake->id->asString();
        $this->database->run(
            'INSERT INTO lakes (id, name, loop_meters, time_zone, text, has_page, spot, outline, way, created_at)'
            . ' VALUES (:id, :name, :loop_meters, :time_zone, :text, :has_page, :spot, :outline, :way, :created_at)'
            . ' ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, loop_meters = EXCLUDED.loop_meters,'
            . ' time_zone = EXCLUDED.time_zone, text = EXCLUDED.text, has_page = EXCLUDED.has_page,'
            . ' spot = EXCLUDED.spot, outline = EXCLUDED.outline, way = EXCLUDED.way',
            [
                'id' => $id,
                'name' => $lake->name->asString(),
                'loop_meters' => $lake->loopMeters,
                'time_zone' => $lake->zone->asString(),
                'text' => $lake->text->asString(),
                'has_page' => $lake->hasPage ? 1 : 0,
                'spot' => $lake->spot?->asString(),
                'outline' => json_encode($lake->outline),
                'way' => json_encode($lake->way),
                'created_at' => Times::write($lake->createdAt),
            ],
        );
        $this->database->run('DELETE FROM lake_laps WHERE lake = :lake', ['lake' => $id]);
        foreach ($lake->laps as $lap) {
            $this->database->run(
                'INSERT INTO lake_laps (id, lake, activities, is_lap, is_by_hand, is_part, title,'
                . ' not_fastest, photos)'
                . ' VALUES (:id, :lake, :activities, :is_lap, :is_by_hand, :is_part, :title, :not_fastest, :photos)',
                [
                    'id' => $lap->id->asString(),
                    'lake' => $id,
                    'activities' => StoredIds::write($lap->activities),
                    'is_lap' => $lap->isLap ? 1 : 0,
                    'is_by_hand' => $lap->isByHand ? 1 : 0,
                    'is_part' => $lap->isPart ? 1 : 0,
                    'title' => $lap->title->asString(),
                    'not_fastest' => $lap->notFastest->orNull(),
                    'photos' => $lap->photos === null ? null : StoredIds::write($lap->photos->photos),
                ],
            );
        }
    }
}
