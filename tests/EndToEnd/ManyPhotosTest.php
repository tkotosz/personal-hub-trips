<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\PickedPhotos;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Domain\Words;
use App\Infrastructure\Hub\HubPhotos;
use App\Infrastructure\Json;
use App\Tests\Support\FakePhotosService;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** The page of a trip with 600 photos: it asks the service photos little, and its answer stays small. */
final class ManyPhotosTest extends TestCase
{
    private const string ID = '0198c2a0-0000-4000-8000-000000000001';

    public function testItsPageAsksForThemTogetherAndCarriesNoPicture(): void
    {
        $service = new FakePhotosService(self::photos());
        $kernel = self::kernel($service);

        $answer = self::ask($kernel, 'thumbnailPath');

        self::assertSame(4, $service->questions, 'how many each day has, and three parts of 200 photos');
        $photos = array_merge(...array_map(static fn (Json $day): array => $day->list('photos'), $answer));
        self::assertCount(600, $photos);
        self::assertSame('/thumbnails/p0.webp', $photos[0]->text('thumbnailPath'));
    }

    public function testAnAppThatAsksForThePicturesStillGetsThem(): void
    {
        $service = new FakePhotosService(self::photos());

        $answer = self::ask(self::kernel($service), 'thumbnail');

        self::assertSame(4 + 60, $service->questions);
        self::assertSame(base64_encode('small 599'), $answer[2]->list('photos')[199]->text('thumbnail'));
    }

    private static function kernel(FakePhotosService $service): Kernel
    {
        $kernel = TestContainer::kernel([Photos::class => new HubPhotos($service->subgraph())]);
        $days = ['2026-05-01', '2026-05-02', '2026-05-03'];
        $trip = new Trip(
            Uuid::fromTrusted(self::ID),
            Name::fromTrusted('Silver Coast'),
            Period::fromTrusted(Day::fromTrusted($days[0]), Day::fromTrusted($days[2])),
            TimeZone::fromTrusted('Europe/London'),
            Words::none(),
            new DateTimeImmutable('2026-05-10T12:00:00Z'),
        );
        foreach ($days as $number => $day) {
            $chosen = PickedPhotos::chosen(array_map(
                static fn (int $photo): HubId => HubId::fromTrusted("p$photo"),
                range(200 * $number, 200 * $number + 199),
            ));
            self::assertInstanceOf(PickedPhotos::class, $chosen);
            $trip = $trip->withDay($trip->day(Day::fromTrusted($day))->showing($chosen));
        }
        $kernel->container()->get(Trips::class)->add($trip);

        return $kernel;
    }

    /** @return list<Photo> */
    private static function photos(): array
    {
        return array_map(static fn (int $number): Photo => new Photo(
            HubId::fromTrusted("p$number"),
            new DateTimeImmutable(sprintf('2026-05-%02dT10:00:00Z', 1 + intdiv($number, 200))),
            false,
            null,
            400,
            300,
            thumbnail: base64_encode("small $number"),
        ), range(0, 599));
    }

    /** @return list<Json> the days */
    private static function ask(Kernel $kernel, string $field): array
    {
        $answer = Json::object(Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ trip(id: "' . self::ID . "\") { days { photos { id $field } } } }",
        ]))));
        self::assertFalse($answer->has('errors'));

        return $answer->in('data')->in('trip')->list('days');
    }
}
