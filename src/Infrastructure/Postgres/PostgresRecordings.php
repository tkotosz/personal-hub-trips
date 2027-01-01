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
    /**
     * Part of each version kept. Another when what is kept of a recording changes: those of before are then read again,
     * also what an older release of this service kept while the new one was starting. 2: with when it ended, and never
     * of a file that could not be read. 3: with more heights, and how far along each place is.
     */
    private const string FORMAT = '3';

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
                ['activity' => $activity->id->asString(), 'version' => self::version($activity)],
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
                'version' => self::version($activity),
                'heights' => json_encode($recording->heights),
                'places' => json_encode($recording->places),
                'ended_at' => Times::write($recording->end),
            ],
        );
    }

    private static function version(Activity $activity): string
    {
        return self::FORMAT . ': ' . $activity->version();
    }

    private static function recording(Row $row): Recording
    {
        $places = [];
        foreach ($row->list('places') as $place) {
            $place = is_array($place) ? array_values($place) : [];
            [$second, $latitude, $longitude, $meters] = [...$place, null, null, null, null];
            if (!is_int($second) || !is_numeric($latitude) || !is_numeric($longitude) || !is_int($meters)) {
                throw new RuntimeException('A stored place of a recording is not one');
            }
            $places[] = [$second, (float) $latitude, (float) $longitude, $meters];
        }

        return Recording::fromStore(
            array_values(array_filter($row->list('heights'), is_int(...))),
            $places,
            Times::read($row->textOrNull('ended_at')),
        );
    }
}
