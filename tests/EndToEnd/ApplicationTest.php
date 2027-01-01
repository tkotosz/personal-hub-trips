<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("trips_trips 0\n", $metrics);
        self::assertStringContainsString("trips_trails 0\n", $metrics);
        self::assertStringContainsString("trips_recordings 0\n", $metrics);
        self::assertStringContainsString("trips_shared 0\n", $metrics);
        self::assertStringContainsString("trips_on_site 0\n", $metrics);
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testANewTripIsShownAtOnceWithItsActivityAndAPhoto(): void
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $at = new DateTimeImmutable('2026-05-01T12:00:00Z');
        $container->get(InMemoryActivities::class)->activities = [
            new Activity(HubId::fromTrusted('a1'), 'cycling', 'Coast road', $at, 600, 4000.0, null, [], null, [], []),
        ];
        $container->get(InMemoryPhotos::class)->photos = [
            'p1' => new Photo(HubId::fromTrusted('p1'), $at, false, null, 400, 300),
        ];

        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createTrip(input: { name: "Silver Coast", from: "2026-05-01", to: "2026-05-02",'
                . ' timeZone: "Europe/London" }) { trip { name cover { id } days { day title photos { id } } }'
                . ' userErrors { code } } }',
        ]));

        self::assertSame(['data' => ['createTrip' => [
            'trip' => [
                'name' => 'Silver Coast',
                'cover' => ['id' => 'p1'],
                'days' => [
                    ['day' => '2026-05-01', 'title' => 'Coast road', 'photos' => [['id' => 'p1']]],
                    ['day' => '2026-05-02', 'title' => null, 'photos' => []],
                ],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }
}
