<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\TrackPoint;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\InventedTrail;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use DateTimeImmutable;
use LogicException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** What an invented owner did along the invented trail, 200 minutes each time, and the photos they took. */
final class WalksContext implements Context
{
    private const int MINUTES = 200;

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
    ) {
    }

    #[Given('these activities along the trail:')]
    public function theseActivities(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $from = (float) self::column($row, 'from');
            $to = (float) self::column($row, 'to');
            $away = (float) self::column($row, 'away');
            // along the trail, and then straight away from it
            $way = [InventedTrail::at($from), InventedTrail::at($to)];
            if ($away > 0.0) {
                $way[] = InventedTrail::at($to, $away);
            }
            $id = self::column($row, 'id');
            $started = new SafeDateTimeImmutable(self::column($row, 'started'));
            $this->activities->activities[] = new Activity(
                HubId::fromTrusted($id),
                self::column($row, 'sport'),
                self::column($row, 'name'),
                $started,
                60 * self::MINUTES,
                1000.0 * (abs($to - $from) + $away),
                null,
                [EncodedLine::of($way)],
                null,
                self::column($row, 'towns') === ''
                    ? []
                    : [new TownReached('t1', self::column($row, 'towns'), 'XW', true)],
                self::column($row, 'summits') === '' ? [] : [new SummitReached(
                    's1',
                    self::column($row, 'summits'),
                    false,
                    400,
                    Position::fromTrusted(...InventedTrail::at($to)),
                    true,
                )],
            );
            $this->activities->recordings[$id] = Recording::of([
                new TrackPoint($started, Position::fromTrusted(...$way[0]), 100.0),
                new TrackPoint(
                    $started->modify('+' . self::MINUTES . ' minutes'),
                    Position::fromTrusted(...$way[1]),
                    100.0,
                ),
            ]);
        }
    }

    #[Given(':name is deleted')]
    public function itIsDeleted(string $name): void
    {
        $gone = $this->activity($name);
        $this->activities->activities = array_values(array_filter(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity !== $gone,
        ));
    }

    #[Given('/^(\d+) photos on "([^"]+)", one every (\d+) minutes$/')]
    public function photosOn(int $count, string $name, int $minutes): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->take($name, $i * $minutes, InventedTrail::at(1.0));
        }
    }

    #[Given('/^a photo (\d+) minutes before "([^"]+)"$/')]
    public function aPhotoBefore(int $minutes, string $name): void
    {
        $this->take($name, -$minutes, InventedTrail::at(0.0));
    }

    #[Given('/^a photo (\d+) minutes after "([^"]+)"$/')]
    public function aPhotoAfter(int $minutes, string $name): void
    {
        $this->take($name, self::MINUTES + $minutes, InventedTrail::at(0.0));
    }

    #[Given('/^a photo on "([^"]+)" after (\d+) minutes, at km (\d+)$/')]
    public function aPhotoAtKm(string $name, int $minutes, int $km): void
    {
        $this->take($name, $minutes, InventedTrail::at($km));
    }

    #[Given('/^a photo on "([^"]+)" after (\d+) minutes, (\d+) km away from the trail$/')]
    public function aPhotoAway(string $name, int $minutes, int $km): void
    {
        $this->take($name, $minutes, InventedTrail::at(5.0, $km));
    }

    #[Given('/^a photo on "([^"]+)" after (\d+) minutes that does not say where$/')]
    public function aPhotoSomewhere(string $name, int $minutes): void
    {
        $this->take($name, $minutes, null);
    }

    #[Given('/^a video on "([^"]+)" after (\d+) minutes$/')]
    public function aVideo(string $name, int $minutes): void
    {
        $this->take($name, $minutes, null, true);
    }

    #[Given('/^photo (\d+) no longer exists$/')]
    public function thePhotoIsGone(int $number): void
    {
        unset($this->photos->photos["photo-$number"]);
    }

    private function activity(string $name): Activity
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name === $name,
        ) ?? throw new LogicException("There is no activity $name");
    }

    /** @param ?array{float, float} $place */
    private function take(string $name, int $minutes, ?array $place, bool $isVideo = false): void
    {
        $id = 'photo-' . (count($this->photos->photos) + 1);
        $this->photos->photos[$id] = new Photo(
            HubId::fromTrusted($id),
            self::later($this->activity($name)->startedAt, $minutes),
            $isVideo,
            $place === null ? null : Position::fromTrusted(...$place),
            400,
            300,
            thumbnail: base64_encode("small $id"),
        );
    }

    private static function later(DateTimeImmutable $time, int $minutes): DateTimeImmutable
    {
        return $time->modify(sprintf('%+d minutes', $minutes));
    }

    /** @param array<array-key, mixed> $row */
    private static function column(array $row, string $name): string
    {
        $value = $row[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
