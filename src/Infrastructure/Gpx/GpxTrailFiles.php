<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpx;

use App\Domain\DrawnStage;
use App\Domain\DrawnStamp;
use App\Domain\DrawnWater;
use App\Domain\FileNotForUs;
use App\Domain\Files;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Plan\DrawnWay;
use App\Domain\Plan\GpxPlace;
use App\Domain\TrailFiles;
use App\Domain\TrailLine;
use DOMElement;
use XMLReader;

/**
 * Trails from GPX files of the hub: each track with its name and number a stage, each waypoint with a name a stamping
 * point. And lakes: each track a shore or a way. Read as a stream, as a long trail has tens of thousands of points.
 */
final readonly class GpxTrailFiles implements TrailFiles
{
    public function __construct(private Files $files)
    {
    }

    public function line(HubId $file): TrailLine|InvalidValue
    {
        $gpx = $this->text($file);
        $drawn = $gpx instanceof InvalidValue ? $gpx : self::drawn($gpx);

        return $drawn instanceof InvalidValue ? $drawn : TrailLine::drawn(...$drawn);
    }

    public function way(HubId $file): DrawnWay|InvalidValue
    {
        $gpx = $this->text($file);

        return $gpx instanceof InvalidValue ? $gpx : $this->wayIn($gpx);
    }

    public function wayIn(string $gpx): DrawnWay|InvalidValue
    {
        $drawn = self::drawn($gpx);

        return $drawn instanceof InvalidValue ? $drawn : DrawnWay::along(array_merge(
            ...array_map(static fn (DrawnStage $track): array => $track->points, $drawn[0]),
        ), self::places($gpx));
    }

    public function lake(HubId $file): DrawnWater|InvalidValue
    {
        $gpx = $this->text($file);
        $drawn = $gpx instanceof InvalidValue ? $gpx : self::drawn($gpx);

        return $drawn instanceof InvalidValue ? $drawn : DrawnWater::of($drawn[0]);
    }

    /** @return ?list<GpxPlace> null when the file does not say where they really are */
    private static function places(string $gpx): ?array
    {
        if (!str_contains($gpx, Waypoint::PLACE)) {
            return null;
        }
        $reader = XMLReader::fromString($gpx, null, LIBXML_NONET | LIBXML_COMPACT);
        $places = [];
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->depth !== 1 || $reader->localName !== 'wpt') {
                continue;
            }
            $element = $reader->expand();
            $place = $element instanceof DOMElement ? new Waypoint($element)->place() : null;
            if ($place !== null) {
                $places[] = $place;
            }
        }

        return $places;
    }

    private function text(HubId $file): string|InvalidValue
    {
        try {
            return $this->files->read($file->asString())
                ?? new InvalidValue('fileId', 'NOT_FOUND', 'There is no such file.');
        } catch (FileNotForUs) {
            return new InvalidValue('fileId', 'NOT_READABLE', 'The file is not in the folder trips/.');
        }
    }

    /** @return array{list<DrawnStage>, list<DrawnStamp>}|InvalidValue */
    private static function drawn(string $gpx): array|InvalidValue
    {
        $isQuiet = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $drawn = $gpx === '' ? null : self::read($gpx);

            return $drawn === null || libxml_get_last_error() !== false
                ? new InvalidValue('fileId', 'NO_GPX', 'This is no GPX file.')
                : $drawn;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($isQuiet);
        }
    }

    /** @return ?array{list<DrawnStage>, list<DrawnStamp>} null when it is XML of something else */
    private static function read(string $gpx): ?array
    {
        // entities are not replaced and nothing is loaded from elsewhere
        $reader = XMLReader::fromString($gpx, null, LIBXML_NONET | LIBXML_COMPACT);
        $stages = $stamps = [];
        $root = null;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            $root ??= $reader->localName;
            if ($root !== 'gpx') {
                return null;
            }
            if ($reader->localName === 'trk') {
                $stages[] = self::stage($reader);
            } elseif ($reader->localName === 'wpt') {
                [$latitude, $longitude] = self::place($reader);
                $name = trim(self::below($reader)['name'] ?? '');
                if ($name !== '') {
                    $stamps[] = new DrawnStamp($name, $latitude, $longitude);
                }
            }
        }

        return $root === null ? null : [$stages, $stamps];
    }

    private static function stage(XMLReader $reader): DrawnStage
    {
        $depth = $reader->depth;
        $number = null;
        $name = '';
        $points = [];
        $isEmpty = $reader->isEmptyElement;
        while (!$isEmpty && $reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->localName === 'trkpt') {
                [$latitude, $longitude] = self::place($reader);
                $height = self::below($reader)['ele'] ?? null;
                $points[] = [$latitude, $longitude, is_numeric($height) ? (float) $height : null];
            } elseif ($reader->depth === $depth + 1 && $reader->localName === 'name') {
                $name = $reader->readString();
            } elseif ($reader->depth === $depth + 1 && $reader->localName === 'number') {
                $text = trim($reader->readString());
                $number = ctype_digit($text) ? (int) $text : null;
            }
        }

        return new DrawnStage($number, $name, $points);
    }

    /** @return array{float, float} NAN when it does not say */
    private static function place(XMLReader $reader): array
    {
        $latitude = $reader->getAttribute('lat');
        $longitude = $reader->getAttribute('lon');

        return [is_numeric($latitude) ? (float) $latitude : NAN, is_numeric($longitude) ? (float) $longitude : NAN];
    }

    /** @return array<string, string> the texts right below the element the reader is on, which is then read */
    private static function below(XMLReader $reader): array
    {
        $texts = [];
        if ($reader->isEmptyElement) {
            return $texts;
        }
        $depth = $reader->depth;
        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === $depth + 1) {
                $texts[$reader->localName] ??= $reader->readString();
            }
        }

        return $texts;
    }
}
