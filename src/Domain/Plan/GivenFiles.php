<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Files;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\TrailFiles;
use App\Domain\Uuid;

/**
 * The GPX files a plan is given with: those that are in the hub already, and new ones as text. A plan with new ones is
 * read twice: once to see that all of it is right, and again when they are in the hub and have an id there.
 */
final class GivenFiles
{
    public const int LARGEST = 2 * 1024 * 1024;

    /** The id of one that is not in the hub yet. */
    private const string NEW = 'new';

    /** @var array<string, GpxFile|InvalidValue> by id */
    private array $inHub = [];
    /** @var array<string, array{gpx: string, path: list<string>}> by file name */
    private array $new = [];
    /** @var array<string, string> the ids of the new ones that were put into the hub, by file name */
    private array $ids = [];

    public function __construct(private readonly TrailFiles $ways, private readonly Files $files)
    {
    }

    /**
     * The one a way was given with.
     *
     * @param ?string $kept the id of the one it has: that one is not asked for again
     * @return ?GpxFile null when it was given without one, or with one that is wrong
     */
    public function ofWay(Given $given, ?string $kept): ?GpxFile
    {
        $gpx = $this->text($given);
        if ($gpx !== null) {
            $name = $given->line('fileName') ?? $given->missing('fileName', '');
            $way = $this->ways->wayIn($gpx);
            if ($way instanceof InvalidValue) {
                $given->wrong('gpx', $way->code, $way->message);

                return null;
            }

            return new GpxFile($this->add($given, 'fileName', $name, $gpx), $name, $way);
        }
        $id = $given->id('fileId');
        $file = $id === null || $id === $kept ? null : $this->inHub(HubId::fromTrusted($id));
        if ($file instanceof InvalidValue) {
            $given->wrong('fileId', $file->code, $file->message);
        }

        return $file instanceof GpxFile ? $file : null;
    }

    /**
     * Of a file that belongs to the plan as a whole: any in the hub, or a new GPX file.
     *
     * @return ?string its id; null when it was given without one, or with one that is wrong
     */
    public function idOf(Given $given, string $name): ?string
    {
        $gpx = $this->text($given);
        if ($gpx === null) {
            return $given->id('fileId');
        }
        $way = $this->ways->wayIn($gpx);
        if ($way instanceof InvalidValue && $way->code === 'NO_GPX') {
            $given->wrong('gpx', $way->code, $way->message);
        }

        return $this->add($given, 'name', self::gpxName($name), $gpx);
    }

    public function inHub(HubId $id): GpxFile|InvalidValue
    {
        return $this->inHub[$id->asString()] ??= $this->read($id);
    }

    /**
     * Puts the new ones into the hub, in the folder of the trip, each as it was given to the last byte. One that is
     * there under the same name is replaced.
     *
     * @param TripPlan $plan as it was read with them
     * @return ?PlanMistakes when one would replace the file of something else in the plan: then none is put there
     */
    public function put(Uuid $trip, TripPlan $plan): ?PlanMistakes
    {
        $mistakes = new PlanMistakes();
        foreach ($plan->files() as [$name, $id]) {
            $name = self::gpxName($name ?? '');
            if ($id !== self::NEW && isset($this->new[$name])) {
                $mistakes->add(new PlanMistake(
                    $this->new[$name]['path'],
                    'TWICE',
                    "Something else in the plan has a file \"$name\": give this one another name, or its fileId.",
                ));
            }
        }
        if ($mistakes->all !== []) {
            return $mistakes;
        }
        foreach ($this->new as $name => $file) {
            $this->ids[$name] = $this->files->put(
                "trips/{$trip->asString()}/$name",
                $file['gpx'],
                'application/gpx+xml',
            );
        }

        return null;
    }

    private static function gpxName(string $name): string
    {
        return str_ends_with(strtolower($name), '.gpx') ? $name : "$name.gpx";
    }

    private function text(Given $given): ?string
    {
        $gpx = $given->bytes('gpx');
        if ($gpx !== null && $given->has('fileId')) {
            $given->wrong('fileId', 'INVALID', 'This is a file of the hub, or a new one as gpx, not both.');
        }
        if ($gpx !== null && strlen($gpx) > self::LARGEST) {
            $given->wrong('gpx', 'TOO_LARGE', sprintf('A GPX file has at most %d MB.', self::LARGEST / 1024 / 1024));

            return null;
        }

        return $gpx;
    }

    /** @return string its id */
    private function add(Given $given, string $field, string $name, string $gpx): string
    {
        if (str_contains($name, '/') || str_contains($name, '\\')) {
            $given->wrong($field, 'INVALID', 'The name of a file has no slash.');
        }
        $name = self::gpxName($name);
        if (($this->new[$name]['gpx'] ?? $gpx) !== $gpx) {
            $given->wrong($field, 'TWICE', 'Another file was given with this name.');
        }
        $this->new[$name] ??= ['gpx' => $gpx, 'path' => $given->pathTo($field)];

        return $this->ids[$name] ?? self::NEW;
    }

    private function read(HubId $id): GpxFile|InvalidValue
    {
        $way = $this->ways->way($id);

        return $way instanceof InvalidValue
            ? $way
            : new GpxFile($id->asString(), $this->files->nameOf($id->asString()), $way);
    }
}
