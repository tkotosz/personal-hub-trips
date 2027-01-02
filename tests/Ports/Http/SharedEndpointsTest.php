<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\OpenSharedFile\Data\SharedFile;
use App\Application\OpenSharedFile\Data\SharedFileQuery;
use App\Application\OpenSharedFile\OpenSharedFile;
use App\Application\OpenSharedPicture\Data\SharedPicture;
use App\Application\OpenSharedPicture\Data\SharedPictureQuery;
use App\Application\OpenSharedPicture\OpenSharedPicture;
use App\Application\OpenSharedSights\Data\SharedSights;
use App\Application\OpenSharedSights\Data\SharedSightsQuery;
use App\Application\OpenSharedSights\OpenSharedSights;
use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Application\OpenSharedTrip\OpenSharedTrip;
use App\Domain\NoSuchTrip;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\StandIn;

/** The routes guests reach, stand-ins in place of their use cases. */
final class SharedEndpointsTest extends TestCase
{
    public function testATrip(): void
    {
        $open = StandIn::giving(new SharedContent('{"name":"Silver Coast"}'));

        $answer = self::get('/trip/abc/data', [OpenSharedTrip::class => $open]);

        self::assertEquals(new SharedTripQuery('abc'), $open->received());
        self::assertSame([200, '{"name":"Silver Coast"}'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('application/json', $answer->getHeaderLine('content-type'));
        self::assertSame('no-store', $answer->getHeaderLine('cache-control'));
        self::assertSame('noindex', $answer->getHeaderLine('x-robots-tag'));
    }

    public function testAPhoto(): void
    {
        $open = StandIn::giving(new SharedPicture('bytes'));

        $answer = self::get('/trip/abc/photos/p1', [OpenSharedPicture::class => $open]);

        self::assertEquals(new SharedPictureQuery('abc', 'p1'), $open->received());
        self::assertSame([200, 'bytes'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('image/webp', $answer->getHeaderLine('content-type'));
        self::assertSame('private, max-age=3600', $answer->getHeaderLine('cache-control'));
        self::assertSame('nosniff', $answer->getHeaderLine('x-content-type-options'));
    }

    public function testAFileOfThePlan(): void
    {
        $open = StandIn::giving(new SharedFile('<gpx/>'));

        $answer = self::get('/trip/abc/files/f1', [OpenSharedFile::class => $open]);

        self::assertEquals(new SharedFileQuery('abc', 'f1'), $open->received());
        self::assertSame([200, '<gpx/>'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('application/gpx+xml', $answer->getHeaderLine('content-type'));
        self::assertSame('nosniff', $answer->getHeaderLine('x-content-type-options'));
    }

    public function testThePicturesOfTheSights(): void
    {
        $open = StandIn::giving(new SharedSights('[{"number":1,"sights":[]}]'));

        $answer = self::get('/trip/abc/sights', [OpenSharedSights::class => $open]);

        self::assertEquals(new SharedSightsQuery('abc'), $open->received());
        self::assertSame('[{"number":1,"sights":[]}]', (string) $answer->getBody());
        self::assertSame('application/json', $answer->getHeaderLine('content-type'));
        self::assertSame('no-store', $answer->getHeaderLine('cache-control'));
    }

    public function testNothingLooksTheSameEverywhere(): void
    {
        $none = [
            OpenSharedTrip::class => StandIn::giving(new NoSuchTrip()),
            OpenSharedPicture::class => StandIn::giving(new NoSuchTrip()),
            OpenSharedFile::class => StandIn::giving(new NoSuchTrip()),
            OpenSharedSights::class => StandIn::giving(new NoSuchTrip()),
        ];
        $trip = self::get('/trip/abc/data', $none);

        self::assertSame([404, 'Not found'], [$trip->getStatusCode(), (string) $trip->getBody()]);
        foreach (['photos/p1', 'files/f1', 'sights'] as $path) {
            $other = self::get("/trip/abc/$path", $none);
            self::assertSame($trip->getStatusCode(), $other->getStatusCode());
            self::assertSame($trip->getHeaders(), $other->getHeaders());
            self::assertSame((string) $trip->getBody(), (string) $other->getBody());
        }
        self::assertSame('no-store', $trip->getHeaderLine('cache-control'));
    }

    /** @param array<class-string, StandIn> $useCases */
    private static function get(string $path, array $useCases): ResponseInterface
    {
        return TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ])->handle(Requests::get($path))->withoutHeader('x-correlation-id');
    }
}
