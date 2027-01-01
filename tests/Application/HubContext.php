<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\Recordings;
use App\Domain\Sky;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\TrackPoint;
use App\Domain\Weather;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\When;
use LogicException;
use Safe\DateTimeImmutable;

/** The activities and the photos the hub has: those of an invented owner. Times are by the trip's clocks. */
final class HubContext implements Context
{
    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
        private readonly OpenTrip $open,
    ) {
    }

    #[Given('these activities:')]
    public function theseActivities(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->activities->activities[] = new Activity(
                HubId::fromTrusted(self::column($row, 'id')),
                self::column($row, 'sport'),
                self::column($row, 'name'),
                new DateTimeImmutable(self::column($row, 'started')),
                60 * (int) self::column($row, 'minutes'),
                1000.0 * (float) self::column($row, 'km'),
                self::column($row, 'climb') === '' ? null : (float) self::column($row, 'climb'),
                [],
                null,
                array_map(
                    static fn (array $town): TownReached => new TownReached($town[0], $town[0], 'XW', $town[1]),
                    self::places(self::column($row, 'towns')),
                ),
                array_map(static fn (array $summit): SummitReached => new SummitReached(
                    $summit[0],
                    $summit[0],
                    false,
                    400,
                    Position::fromTrusted(10.0, 20.0),
                    $summit[1],
                ), self::places(self::column($row, 'summits'))),
            );
        }
    }

    #[Given(':cold had :low degrees and :warm :high')]
    public function theyHadDegrees(string $cold, int $low, string $warm, int $high): void
    {
        $this->replace($cold, self::weather((float) $low));
        $this->replace($warm, self::weather((float) $high));
    }

    #[Given('/^"([^"]+)" went from ([\d.]+), ([\d.]+) to ([\d.]+), ([\d.]+)$/')]
    public function itWent(
        string $name,
        float $latitude,
        float $longitude,
        float $toLatitude,
        float $toLongitude,
    ): void {
        $start = Position::fromTrusted($latitude, $longitude);
        $this->record($name, $start, 100.0, Position::fromTrusted($toLatitude, $toLongitude), 300.0);
    }

    #[Given('these start and end at, in meters:')]
    public function theyStartAndEndAt(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->record(
                self::column($row, 'name'),
                Position::fromTrusted(10.0, 20.0),
                (float) self::column($row, 'start'),
                Position::fromTrusted(12.0, 24.0),
                (float) self::column($row, 'end'),
            );
        }
    }

    #[Given('/^"([^"]+)" was recorded until "([^"]+)"$/')]
    public function itWasRecordedUntil(string $name, string $end, Recordings $recordings): void
    {
        $activity = $this->activity($name);
        $recordings->keep($activity, Recording::of([
            new TrackPoint($activity->startedAt, Position::fromTrusted(10.0, 20.0), 100.0),
            new TrackPoint(new DateTimeImmutable($end), Position::fromTrusted(10.0, 20.0), 100.0),
        ]));
    }

    /** Nobody has read it yet, unlike the one above. */
    #[Given('/^the recording of "([^"]+)" goes until "([^"]+)"$/')]
    public function itsRecordingGoesUntil(string $name, string $end): void
    {
        $activity = $this->activity($name);
        $this->activities->recordings[$activity->id->asString()] = Recording::of([
            new TrackPoint($activity->startedAt, null, 100.0),
            new TrackPoint(new DateTimeImmutable($end), null, 100.0),
        ]);
    }

    #[Given('recordings cannot be read')]
    public function recordingsCannotBeRead(): void
    {
        $this->activities->areRecordingsReadable = false;
    }

    #[When('recordings can be read again')]
    public function recordingsCanBeRead(): void
    {
        $this->activities->areRecordingsReadable = true;
    }

    #[Given('no pictures can be made')]
    public function noPictures(): void
    {
        $this->photos->makesPictures = false;
    }

    #[Given('/^(\d+) photos on (\S+), one every (\d+) minutes from (\S+)$/')]
    public function photosOn(int $count, string $day, int $minutes, string $from): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->take($day, $from, $i * $minutes, Position::fromTrusted(10.0, 20.0));
        }
    }

    #[Given('/^a video on (\S+) at (\S+)$/')]
    public function aVideo(string $day, string $time): void
    {
        $this->take($day, $time, 0, null, isVideo: true);
    }

    #[Given('/^a photo without a position on (\S+) at (\S+)$/')]
    public function aPhotoWithoutPosition(string $day, string $time): void
    {
        $this->take($day, $time, 0, null);
    }

    #[Given('/^a photo on (\S+) at (\S+), taken at (\d+), (\d+)$/')]
    public function aPhotoAt(string $day, string $time, int $latitude, int $longitude): void
    {
        $this->take($day, $time, 0, Position::fromTrusted($latitude, $longitude));
    }

    #[Given('the photo of :time no longer exists')]
    public function thePhotoIsGone(string $time): void
    {
        foreach ($this->photos->photos as $id => $photo) {
            if ($photo->takenAt->setTimezone($this->open->trip()->zone->zone())->format('H:i') === $time) {
                unset($this->photos->photos[$id]);
            }
        }
    }

    private function take(string $day, string $time, int $minutes, ?Position $position, bool $isVideo = false): void
    {
        // a day of the trip as its clocks were when the photo was taken
        $midnight = Day::fromTrusted($day)->in($this->open->trip()->zone)->from;
        [$hour, $minute] = explode(':', $time);
        $takenAt = $midnight->modify(sprintf('+%d minutes', 60 * (int) $hour + (int) $minute + $minutes));
        $id = 'photo-' . (count($this->photos->photos) + 1);
        $this->photos->photos[$id] = new Photo(
            HubId::fromTrusted($id),
            $takenAt,
            $isVideo,
            $position,
            400,
            300,
            thumbnail: base64_encode("small $id"),
        );
    }

    private function record(string $name, Position $start, float $from, Position $end, float $to): void
    {
        $activity = $this->activity($name);
        $this->activities->recordings[$activity->id->asString()] = Recording::of([
            new TrackPoint($activity->startedAt, $start, $from),
            new TrackPoint($activity->startedAt->modify("+$activity->durationSeconds seconds"), $end, $to),
        ]);
    }

    private function activity(string $name): Activity
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name === $name,
        ) ?? throw new LogicException("There is no activity $name");
    }

    private function replace(string $name, Weather $weather): void
    {
        $this->activities->activities = array_map(
            static fn (Activity $activity): Activity => $activity->name !== $name ? $activity : new Activity(
                $activity->id,
                $activity->sport,
                $activity->name,
                $activity->startedAt,
                $activity->durationSeconds,
                $activity->distanceMeters,
                $activity->elevationGainMeters,
                $activity->route,
                $weather,
                $activity->towns,
                $activity->summits,
            ),
            $this->activities->activities,
        );
    }

    private static function weather(float $degrees): Weather
    {
        return new Weather($degrees, $degrees, $degrees, $degrees, Sky::Clear, true, 3.0, 5.0, 270);
    }

    /** @param array<array-key, mixed> $row */
    private static function column(array $row, string $name): string
    {
        $value = $row[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /** @return list<array{string, bool}> names, and whether each was new (written with a star) */
    private static function places(string $names): array
    {
        return array_map(
            static fn (string $name): array => [rtrim($name, '*'), str_ends_with($name, '*')],
            $names === '' ? [] : explode(', ', $names),
        );
    }
}
