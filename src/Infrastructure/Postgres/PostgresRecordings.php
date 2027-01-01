<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Activity;
use App\Domain\Recording;
use App\Domain\Recordings;
use RuntimeException;

use function Safe\json_encode;

/** The recordings in the table `recordings`. */
final readonly class PostgresRecordings implements Recordings
{
    public function __construct(private Database $database)
    {
    }

    public function of(array $activities): array
    {
        $kept = [];
        foreach ($activities as $activity) {
            $row = $this->database->rows(
                'SELECT heights, places, ' . Times::column('ended_at')
                . ' FROM recordings WHERE activity = :activity AND version = :version',
                ['activity' => $activity->id->asString(), 'version' => $activity->version()],
            )[0] ?? null;
            if ($row !== null) {
                $kept[$activity->id->asString()] = self::recording($row);
            }
        }

        return $kept;
    }

    public function keep(Activity $activity, Recording $recording): void
    {
        $this->database->run(
            'INSERT INTO recordings (activity, version, heights, places, ended_at)'
            . ' VALUES (:activity, :version, :heights, :places, :ended_at) ON CONFLICT (activity) DO UPDATE SET'
            . ' version = EXCLUDED.version, heights = EXCLUDED.heights, places = EXCLUDED.places,'
            . ' ended_at = EXCLUDED.ended_at',
            [
                'activity' => $activity->id->asString(),
                'version' => $activity->version(),
                'heights' => json_encode($recording->heights),
                'places' => json_encode($recording->places),
                'ended_at' => Times::write($recording->end),
            ],
        );
    }

    private static function recording(Row $row): Recording
    {
        $places = [];
        foreach ($row->list('places') as $place) {
            $place = is_array($place) ? array_values($place) : [];
            [$second, $latitude, $longitude] = [$place[0] ?? null, $place[1] ?? null, $place[2] ?? null];
            if (!is_int($second) || !is_numeric($latitude) || !is_numeric($longitude)) {
                throw new RuntimeException('A stored place of a recording is not one');
            }
            $places[] = [$second, (float) $latitude, (float) $longitude];
        }

        return Recording::fromStore(
            array_values(array_filter($row->list('heights'), is_int(...))),
            $places,
            Times::read($row->textOrNull('ended_at')),
        );
    }
}
