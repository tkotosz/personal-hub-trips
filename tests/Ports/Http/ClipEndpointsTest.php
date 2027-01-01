<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\OpenPublicClip\Data\PublicClipQuery;
use App\Application\OpenPublicClip\OpenPublicClip;
use App\Application\OpenSharedClip\Data\SharedClipQuery;
use App\Application\OpenSharedClip\OpenSharedClip;
use App\Domain\ClipPart;
use App\Domain\ClipRange;
use App\Domain\NoSuchPage;
use App\Domain\NoSuchTrip;
use App\Domain\PastItsEnd;
use App\Presentation\Http\Shared\ClipAnswer;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\StandIn;

use function Safe\ini_get;
use function Safe\ini_set;

/** The clips guests and visitors play, stand-ins in place of their use cases. */
final class ClipEndpointsTest extends TestCase
{
    private const string SHARED = '/trip/abc/photos/p1/clip';
    private const string PUBLIC = '/pictures/p1/clip';

    public function testAllOfAClip(): void
    {
        $all = StandIn::giving(new ClipPart(null, 6, 6, ['mov', 'ing']));

        $shared = self::get(self::SHARED, $all);
        self::assertEquals(new SharedClipQuery('abc', 'p1'), $all->received());
        $public = self::get(self::PUBLIC, $all);
        self::assertEquals(new PublicClipQuery('p1'), $all->received());

        foreach ([$shared, $public] as $answer) {
            self::assertSame([200, 'moving'], [$answer->getStatusCode(), (string) $answer->getBody()]);
            self::assertSame('video/mp4', $answer->getHeaderLine('content-type'));
            self::assertSame('6', $answer->getHeaderLine('content-length'));
            self::assertSame('bytes', $answer->getHeaderLine('accept-ranges'));
            self::assertFalse($answer->hasHeader('content-range'));
            self::assertSame('nosniff', $answer->getHeaderLine('x-content-type-options'));
            self::assertSame('same-origin', $answer->getHeaderLine('cross-origin-resource-policy'));
        }
        // as their pictures
        self::assertSame('private, max-age=3600', $shared->getHeaderLine('cache-control'));
        self::assertSame('noindex', $shared->getHeaderLine('x-robots-tag'));
        self::assertSame('public, max-age=300', $public->getHeaderLine('cache-control'));
        self::assertFalse($public->hasHeader('x-robots-tag'));
    }

    public function testAPartOfIt(): void
    {
        foreach ([self::SHARED, self::PUBLIC] as $path) {
            $answer = self::get($path, StandIn::giving(new ClipPart(2, 3, 6, ['vin'])), ['range' => 'bytes=2-4']);

            self::assertSame([206, 'vin'], [$answer->getStatusCode(), (string) $answer->getBody()]);
            self::assertSame('3', $answer->getHeaderLine('content-length'));
            self::assertSame('bytes 2-4/6', $answer->getHeaderLine('content-range'));
            self::assertSame('bytes', $answer->getHeaderLine('accept-ranges'));
        }
    }

    public function testItMayTakeLongerThanOtherAnswers(): void
    {
        $limit = ini_get('max_execution_time');
        ini_set('max_execution_time', '300');
        try {
            self::get(self::PUBLIC, StandIn::giving(new ClipPart(null, 6, 6, ['moving'])));
            self::assertSame('0', ini_get('max_execution_time'));
        } finally {
            ini_set('max_execution_time', $limit);
        }
    }

    public function testPastItsEnd(): void
    {
        foreach ([self::SHARED, self::PUBLIC] as $path) {
            $answer = self::get($path, StandIn::giving(new PastItsEnd(6)), ['range' => 'bytes=9-']);

            self::assertSame(416, $answer->getStatusCode());
            self::assertSame('bytes */6', $answer->getHeaderLine('content-range'));
            self::assertSame('no-store', $answer->getHeaderLine('cache-control'));
        }
    }

    /** @return iterable<string, array{array<string, string>, ?ClipRange}> */
    public static function ranges(): iterable
    {
        yield 'none' => [[], null];
        yield 'from one to another' => [['range' => 'bytes=0-1'], new ClipRange(0, 1)];
        yield 'to the end: not more than a part' => [['range' => 'bytes=10-'], new ClipRange(10, 9 + ClipAnswer::PART)];
        yield 'more than a part' => [['range' => 'bytes=0-99999999'], new ClipRange(0, ClipAnswer::PART - 1)];
        yield 'the last ones' => [['range' => 'bytes=-500'], new ClipRange(null, 500)];
        yield 'two at once' => [['range' => 'bytes=0-1,4-5'], null];
        yield 'another unit' => [['range' => 'seconds=0-1'], null];
        yield 'nothing' => [['range' => 'bytes=-'], null];
        yield 'of the clip it knows' => [['range' => 'bytes=0-1', 'if-range' => '"abc"'], null];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('ranges')]
    public function testWhatAPlayerAsksFor(array $headers, ?ClipRange $range): void
    {
        $open = StandIn::giving(new ClipPart(null, 0, 0, []));

        self::get(self::PUBLIC, $open, $headers);
        self::assertEquals(new PublicClipQuery('p1', $range), $open->received());
        self::get(self::SHARED, $open, $headers);
        self::assertEquals(new SharedClipQuery('abc', 'p1', $range), $open->received());
    }

    public function testHowLargeItIs(): void
    {
        $open = StandIn::giving(new ClipPart(null, 6, 6, []));

        $answer = self::get(self::PUBLIC, $open, ['range' => 'bytes=0-1'], 'HEAD');

        self::assertEquals(new PublicClipQuery('p1', null, false), $open->received());
        self::assertSame([200, ''], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('6', $answer->getHeaderLine('content-length'));
        self::get(self::SHARED, $open, [], 'HEAD');
        self::assertEquals(new SharedClipQuery('abc', 'p1', null, false), $open->received());
    }

    public function testNothingLooksTheSameEverywhere(): void
    {
        $shared = self::get(self::SHARED, StandIn::giving(new NoSuchTrip()));
        $public = self::get(self::PUBLIC, StandIn::giving(new NoSuchPage()), ['range' => 'bytes=9-']);
        $picture = TestContainer::kernel()->handle(Requests::get('/pictures/p1/small'));

        self::assertSame([404, 'Not found'], [$shared->getStatusCode(), (string) $shared->getBody()]);
        self::assertSame((string) $shared->getBody(), (string) $public->getBody());
        self::assertSame($shared->getHeaders(), $public->getHeaders());
        self::assertSame($picture->withoutHeader('x-correlation-id')->getHeaders(), $public->getHeaders());
    }

    /** @param array<string, string> $headers */
    private static function get(
        string $path,
        StandIn $open,
        array $headers = [],
        string $method = 'GET',
    ): ResponseInterface {
        $request = Requests::to($method, $path);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([
                OpenSharedClip::class => $open,
                OpenPublicClip::class => $open,
            ]),
        ])->handle($request)->withoutHeader('x-correlation-id');
    }
}
