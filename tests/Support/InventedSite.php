<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Activity;
use App\Domain\AdventureId;
use App\Domain\Day;
use App\Domain\DrawnStage;
use App\Domain\DrawnStamp;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lap;
use App\Domain\Name;
use App\Domain\OnWay;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\PickedPhotos;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\Sky;
use App\Domain\Slug;
use App\Domain\SummitReached;
use App\Domain\TimeZone;
use App\Domain\TownReached;
use App\Domain\Trail;
use App\Domain\TrailAnswer;
use App\Domain\TrailKind;
use App\Domain\TrailLine;
use App\Domain\TrailSource;
use App\Domain\Trip;
use App\Domain\TripDay;
use App\Domain\Uuid;
use App\Domain\Weather;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use DateTimeImmutable;
use LogicException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/**
 * An invented trip, an invented trail and an invented lake with everything a page can show, any number of days, outings
 * and photos of them. All that visitors of the owner's site must never see has "secret" in it.
 */
final readonly class InventedSite
{
    public const string FIRST_DAY = '2026-05-01';
    private const int POINTS = 40;

    private function __construct()
    {
    }

    /** Its last day is over for long. */
    public static function later(): DateTimeImmutable
    {
        return new SafeDateTimeImmutable('2026-12-10T12:00:00Z');
    }

    public static function page(
        Trip|Trail|Lake $adventure,
        bool $withNotes = true,
        string $key = 'secret-key',
    ): SitePage {
        $slug = Slug::fromTrusted(match (true) {
            $adventure instanceof Trip => 'silver-coast',
            $adventure instanceof Trail => 'silver-way',
            $adventure instanceof Lake => 'around-mirror-lake',
        });
        $source = $adventure instanceof Trail
            ? TrailSource::fromTrusted('Lantern Club', 'https://lanterns.example.org/')
            : null;

        return new SitePage(AdventureId::of($adventure), $slug, $withNotes, self::later(), $key, $source);
    }

    /** The second photo of each day is its main one. */
    public static function trip(int $days = 2, int $photos = 2): Trip
    {
        $period = Period::fromTrusted(self::day(0), self::day($days - 1));
        $decided = $captions = [];
        foreach ($period->days as $number => $day) {
            $picked = PickedPhotos::chosen(self::photoIds($number, $photos));
            $decided[$day->asString()] = TripDay::fromStore(
                $day,
                Words::none(),
                Words::fromTrusted("Wind on day $number"),
                $picked instanceof PickedPhotos ? $picked : throw new LogicException('Too many photos'),
                self::photoIds($number, $photos)[1] ?? null,
            );
            foreach (self::photoIds($number, $photos) as $photo) {
                $captions[$photo->asString()] = Words::fromTrusted('Low tide');
            }
        }

        return new Trip(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000001'),
            Name::fromTrusted('Silver Coast'),
            $period,
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('Sun and wind'),
            self::later(),
            null,
            $decided,
            $captions,
            [HubId::fromTrusted('secret-left-out'), HubId::fromTrusted('secret-declined')],
        );
    }

    /** Each outing does the stage of its number (`line()`), and its second photo is its main one. */
    public static function trail(int $outings = 2, int $photos = 2): Trail
    {
        $answers = [
            'secret-declined' => TrailAnswer::of(HubId::fromTrusted('secret-declined'), false),
        ];
        for ($number = 0; $number < $outings; $number++) {
            $picked = PickedPhotos::chosen(self::photoIds($number, $photos));
            $answers["secret-activity-$number"] = TrailAnswer::fromStore(
                HubId::fromTrusted("secret-activity-$number"),
                true,
                Words::fromTrusted("Fog on outing $number"),
                $picked instanceof PickedPhotos ? $picked : throw new LogicException('Too many photos'),
                self::photoIds($number, $photos)[1] ?? null,
            );
        }

        return new Trail(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000002'),
            Name::fromTrusted('Silver Way'),
            TrailKind::OnFoot,
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('From gate to gate'),
            31_000,
            self::later(),
            null,
            $answers,
        );
    }

    /**
     * Its laps are the activities of `source()`, one a day. The first one does not count as the fastest. Two more are
     * not for visitors: one the owner said was none, and one with a ride that is kept off the site (`lakeSource()`).
     */
    public static function lake(int $laps = 2, int $photos = 2): Lake
    {
        $all = [
            self::lap('secret-left-out', [], 'secret title')->said(false),
            self::lap('secret-declined', [], 'secret title'),
        ];
        for ($number = 0; $number < $laps; $number++) {
            $lap = self::lap("secret-activity-$number", self::photoIds($number, $photos), $number === 0 ? 'Fog' : '');
            $all[] = $number === 0 ? $lap->notTheFastest(Words::fromTrusted('The gate was closed')) : $lap;
        }

        return new Lake(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000003'),
            Name::fromTrusted('Mirror Lake'),
            11_000,
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('Once around the water'),
            true,
            HubId::fromTrusted('secret-spot'),
            [EncodedLine::of([[10.0, 20.0], [10.0, 20.023], [10.0225, 20.023], [10.0225, 20.0], [10.0, 20.0]])],
            [],
            self::later(),
            $all,
        );
    }

    /** What the services say of the rides of `lake()`. */
    public static function lakeSource(int $laps = 2, int $photos = 2): SiteSource
    {
        $source = self::source($laps, $photos);

        return new SiteSource(array_map(static fn (Activity $ride): Activity => new Activity(
            $ride->id,
            'cycling',
            $ride->name,
            $ride->startedAt,
            $ride->durationSeconds,
            $ride->distanceMeters,
            $ride->elevationGainMeters,
            $ride->route,
            null,
            [],
            [],
            $ride->endedAt,
            $ride->id->asString() === 'secret-declined',
        ), $source->activities), [], $source->photos);
    }

    /** @param int $count of stages, 10 km each */
    public static function line(int $count = 3): TrailLine
    {
        $stages = $stamps = [];
        for ($number = 1; $number <= $count; $number++) {
            $from = 10.0 * ($number - 1);
            $stages[] = new DrawnStage($number, "Gate $number", [
                [...InventedTrail::at($from), 100.0],
                [...InventedTrail::at($from + 5.0), 400.0],
                [...InventedTrail::at($from + 10.0), 100.0],
            ]);
            $stamps[] = new DrawnStamp("Stamp $number", ...InventedTrail::at($from + 5.0));
        }
        $line = TrailLine::drawn($stages, $stamps);

        return $line instanceof TrailLine ? $line : throw new LogicException('That is no line');
    }

    /** What the services say: an activity a day, on the stage of its number (`line()`), and what is not of it. */
    public static function source(int $days = 2, int $photos = 2): SiteSource
    {
        $activities = $heights = $taken = $onWay = [];
        for ($number = 0; $number < $days; $number++) {
            $activities[] = self::activity("secret-activity-$number", "Walk $number", 'hiking', $number);
            $heights["secret-activity-$number"] = array_fill(0, Recording::HEIGHTS, 120);
            foreach (self::photoIds($number, $photos) as $i => $id) {
                $taken[$id->asString()] = new Photo(
                    $id,
                    self::morning($number)->modify("+$i minutes"),
                    $i === 1,
                    Position::fromTrusted(...InventedTrail::at(10.0 * $number + 3.0)),
                    400,
                    300,
                    "secret-file-$number-$i",
                    base64_encode("small $number $i"),
                    $i === 1 ? "secret-clip-$number-$i" : null,
                );
                $onWay[$id->asString()] = new OnWay(HubId::fromTrusted("secret-activity-$number"), 0.3);
            }
        }
        foreach (['left-out' => 'hiking', 'virtual' => 'virtual_ride', 'declined' => 'hiking'] as $what => $sport) {
            $activities[] = self::activity("secret-$what", "secret $what", $sport, 0);
        }

        return new SiteSource($activities, $heights, $taken, onWay: $onWay);
    }

    public static function day(int $number): Day
    {
        return Day::of(self::morning($number), TimeZone::fromTrusted('Europe/London'));
    }

    private static function morning(int $day): DateTimeImmutable
    {
        return new SafeDateTimeImmutable(self::FIRST_DAY . 'T07:15:00Z')->modify("+$day days");
    }

    /** @return list<HubId> */
    private static function photoIds(int $day, int $count): array
    {
        return array_map(
            static fn (int $i): HubId => HubId::fromTrusted("secret-photo-$day-$i"),
            $count === 0 ? [] : range(0, $count - 1),
        );
    }

    /** @param list<HubId> $photos */
    private static function lap(string $ride, array $photos, string $title): Lap
    {
        $picked = PickedPhotos::chosen($photos);

        return Lap::of(RandomUuid::next(), [HubId::fromTrusted($ride)], true, false)
            ->titled(Words::fromTrusted($title))
            ->showing($picked instanceof PickedPhotos ? $picked : throw new LogicException('Too many photos'));
    }

    private static function activity(string $id, string $name, string $sport, int $number): Activity
    {
        $way = array_map(
            static fn (int $i): array => InventedTrail::at(10.0 * $number + 10.0 * $i / self::POINTS),
            range(0, self::POINTS),
        );

        return new Activity(
            HubId::fromTrusted($id),
            $sport,
            $name,
            self::morning($number),
            7200,
            10_000.0,
            310.0,
            [EncodedLine::of($way)],
            new Weather(18.3, -0.4, 21.5, -77.0, Sky::Clear, true, 3.4, 9.6, 247),
            [new TownReached('secret-town', 'Mill', 'secret-country', true)],
            [new SummitReached('secret-summit', 'Owl Rock', false, 400, Position::fromTrusted(10.0, 20.0), true)],
            self::morning($number)->modify('+2 hours'),
        );
    }
}
