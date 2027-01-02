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
    /** @var array<string, DrawnWay|InvalidValue> by content */
    private array $read = [];
    /** @var array<string, array{name: string, gpx: string}> by name and content */
    private array $new = [];
    /** @var array<string, string> the ids of the new ones that were put into the hub, by the same */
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
        $id = $gpx === null ? $given->id('fileId') : null;
        $file = match (true) {
            $gpx !== null => $this->made($given, $gpx),
            $id !== null && $id !== $kept => $this->inHub(HubId::fromTrusted($id)),
            default => null,
        };
        if ($file instanceof GpxFile && $file->way instanceof InvalidValue && !$given->has('line')) {
            $file = $file->way;
        }
        if ($file instanceof InvalidValue) {
            $given->wrong($gpx === null ? 'fileId' : 'gpx', $file->code, $file->message);

            return null;
        }

        return $file;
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
        $way = $this->wayIn($gpx);
        if ($way instanceof InvalidValue && !self::isGpx($way)) {
            $given->wrong('gpx', $way->code, $way->message);
        }

        return $this->add($given, 'name', self::gpxName($name), $gpx);
    }

    /**
     * A new one that was made here, not given.
     *
     * @param string $name that of the one it is made from
     */
    public function of(string $name, string $gpx): GpxFile|InvalidValue
    {
        $way = $this->wayIn($gpx);

        return $way instanceof InvalidValue ? $way : new GpxFile($this->newId(self::gpxName($name), $gpx), $name, $way);
    }

    /** One in the hub a way can be drawn from. */
    public function drawn(HubId $id): GpxFile|InvalidValue
    {
        $file = $this->inHub($id);

        return $file instanceof GpxFile && $file->way instanceof InvalidValue ? $file->way : $file;
    }

    /**
     * Puts the new ones into the hub, in the folder of the trip, each as it was given to the last byte. No file that is
     * there is replaced: a plan may still have it, also when this change is refused after all. Another one of the same
     * name gets a number, as day-1 (2).gpx.
     */
    public function put(Uuid $trip): void
    {
        foreach ($this->new as $key => ['name' => $name, 'gpx' => $gpx]) {
            $path = "trips/{$trip->asString()}/" . substr($name, 0, -4);
            $extension = substr($name, -4);
            $number = 1;
            do {
                $numbered = $path . ($number === 1 ? '' : " ($number)") . $extension;
                $id = $this->files->put($numbered, $gpx, 'application/gpx+xml');
                $number++;
            } while ($id === null);
            $this->ids[$key] = $id;
        }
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

    /** A new one, for a way. */
    private function made(Given $given, string $gpx): GpxFile|InvalidValue
    {
        $name = $given->line('fileName') ?? $given->missing('fileName', '');
        $way = $this->wayIn($gpx);

        return $way instanceof InvalidValue && !self::isGpx($way)
            ? $way
            : new GpxFile($this->add($given, 'fileName', $name, $gpx), $name, $way);
    }

    /** @return string its id */
    private function add(Given $given, string $field, string $name, string $gpx): string
    {
        if (str_contains($name, '/') || str_contains($name, '\\')) {
            $given->wrong($field, 'INVALID', 'The name of a file has no slash.');
        }
        $name = self::gpxName($name);

        return $this->newId($name, $gpx);
    }

    private function newId(string $name, string $gpx): string
    {
        $key = "$name " . hash('sha256', $gpx);
        $this->new[$key] = ['name' => $name, 'gpx' => $gpx];

        return $this->ids[$key] ?? self::NEW;
    }

    /** What is given is read twice, and that takes a while for a long way with many places. */
    private function wayIn(string $gpx): DrawnWay|InvalidValue
    {
        return $this->read[hash('sha256', $gpx)] ??= $this->ways->wayIn($gpx);
    }

    private function inHub(HubId $id): GpxFile|InvalidValue
    {
        return $this->inHub[$id->asString()] ??= $this->readInHub($id);
    }

    private function readInHub(HubId $id): GpxFile|InvalidValue
    {
        $way = $this->ways->way($id);

        return $way instanceof InvalidValue && !self::isGpx($way)
            ? $way
            : new GpxFile($id->asString(), $this->files->nameOf($id->asString()), $way);
    }

    /** Whether the file is one all the same, only without a way that can be drawn. */
    private static function isGpx(InvalidValue $why): bool
    {
        return in_array($why->code, ['NO_LINE', 'NO_HEIGHTS'], true);
    }
}
