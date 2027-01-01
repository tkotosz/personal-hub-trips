<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\ClipPart;
use App\Domain\ClipRange;
use App\Domain\FileNotForUs;
use App\Domain\PastItsEnd;
use App\Domain\SourceUnavailable;
use App\Infrastructure\Hub\HubClips;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\preg_match;

/** The clips read from the service files, part by part. */
final class HubClipsTest extends TestCase
{
    /** @var list<string> what the service was asked: the method, the address and the part */
    private array $asked = [];

    public function testAllOfIt(): void
    {
        $clip = $this->holding('moving')->open('c1', null, true);

        self::assertInstanceOf(ClipPart::class, $clip);
        self::assertSame([null, 6, 6], [$clip->first, $clip->length, $clip->size]);
        self::assertSame('moving', self::read($clip));
        self::assertSame(['HEAD http://files.test/ids/c1 ', 'GET http://files.test/ids/c1 0-5'], $this->asked);
    }

    /** @return iterable<string, array{ClipRange, string, int}> */
    public static function ranges(): iterable
    {
        yield 'from one to another' => [new ClipRange(2, 4), 'vin', 2];
        yield 'to its end' => [new ClipRange(2, null), 'ving', 2];
        yield 'past its end' => [new ClipRange(4, 99), 'ng', 4];
        yield 'the last ones' => [new ClipRange(null, 3), 'ing', 3];
        yield 'more than there are' => [new ClipRange(null, 99), 'moving', 0];
    }

    #[DataProvider('ranges')]
    public function testAPart(ClipRange $range, string $bytes, int $first): void
    {
        $clip = $this->holding('moving')->open('c1', $range, true);

        self::assertInstanceOf(ClipPart::class, $clip);
        self::assertSame([$first, strlen($bytes), 6], [$clip->first, $clip->length, $clip->size]);
        self::assertSame($bytes, self::read($clip));
    }

    /** @return iterable<string, array{ClipRange}> */
    public static function rangesOutside(): iterable
    {
        yield 'after it' => [new ClipRange(6, null)];
        yield 'backwards' => [new ClipRange(4, 2)];
        yield 'the last none' => [new ClipRange(null, 0)];
    }

    #[DataProvider('rangesOutside')]
    public function testPastItsEnd(ClipRange $range): void
    {
        self::assertEquals(new PastItsEnd(6), $this->holding('moving')->open('c1', $range, true));
    }

    public function testHowLargeItIs(): void
    {
        self::assertEquals(new ClipPart(null, 6, 6, []), $this->holding('moving')->open('c1', null, false));
    }

    public function testOneLargerThanTheMemoryThereIsIsReadInPieces(): void
    {
        $size = 300 * 1_048_576 + 7;
        $clip = new HubClips(new MockHttpClient(
            static function (string $method, string $url, array $options) use ($size): MockResponse {
                $part = self::partIn($options);
                $length = $part === null ? $size : $part[1] - $part[0] + 1;

                return new MockResponse($part === null ? '' : str_repeat('x', $length), [
                    'http_code' => $part === null ? 200 : 206,
                    'response_headers' => ["content-length: $length"],
                ]);
            },
        ), 'http://files.test', 'secret')->open('c1', null, true);
        self::assertInstanceOf(ClipPart::class, $clip);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $length = 0;
        foreach ($clip->bytes as $bytes) {
            $length += strlen($bytes);
        }

        self::assertSame($size, $length);
        self::assertLessThan(8 * 1_048_576, memory_get_peak_usage() - $before);
    }

    public function testThePartsAreWaitedForLongerThanItsSize(): void
    {
        $waits = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$waits) {
            $waits[$method] = $options['timeout'] ?? null;

            return new MockResponse($method === 'HEAD' ? '' : 'moving', [
                'http_code' => $method === 'HEAD' ? 200 : 206,
                'response_headers' => ['content-length: 6'],
            ]);
        });
        $clip = new HubClips($http, 'http://files.test', 'secret')->open('c1', null, true);
        self::assertInstanceOf(ClipPart::class, $clip);

        self::assertSame('moving', self::read($clip));
        self::assertEquals(['HEAD' => 30, 'GET' => 120], $waits);
    }

    public function testOneThatIsGone(): void
    {
        self::assertNull(self::answering(404)->open('c1', null, true));
    }

    public function testOneOfAnotherService(): void
    {
        $this->expectException(FileNotForUs::class);

        self::answering(403)->open('c1', null, true);
    }

    public function testAServiceThatIsDown(): void
    {
        $this->expectException(SourceUnavailable::class);

        self::answering(502)->open('c1', null, true);
    }

    public function testAServiceThatBreaksOff(): void
    {
        $clip = self::answering(200, 502)->open('c1', null, true);
        self::assertInstanceOf(ClipPart::class, $clip);
        $this->expectException(SourceUnavailable::class);

        self::assertSame('', self::read($clip));
    }

    /** The service files with one clip in it, answering as it does. */
    private function holding(string $clip): HubClips
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($clip): MockResponse {
            self::assertStringContainsString('Bearer secret', json_encode($options['headers'] ?? null));
            $part = self::partIn($options);
            $this->asked[] = "$method $url " . implode('-', $part ?? []);
            $bytes = $part === null ? $clip : substr($clip, $part[0], $part[1] - $part[0] + 1);

            return new MockResponse($method === 'HEAD' ? '' : $bytes, [
                'http_code' => $part === null ? 200 : 206,
                'response_headers' => ['content-length: ' . strlen($bytes)],
            ]);
        });

        return new HubClips($http, 'http://files.test', 'secret');
    }

    private static function read(ClipPart $clip): string
    {
        return implode('', [...$clip->bytes]);
    }

    /**
     * @param array<array-key, mixed> $options of a request
     * @return ?array{int, int} the first and the last byte it asks for
     */
    private static function partIn(array $options): ?array
    {
        preg_match('/bytes=(\d+)-(\d+)/', json_encode($options['headers'] ?? null), $asked);

        return isset($asked[1], $asked[2]) ? [(int) $asked[1], (int) $asked[2]] : null;
    }

    private static function answering(int ...$statuses): HubClips
    {
        return new HubClips(new MockHttpClient(array_map(
            static fn (int $status): MockResponse => new MockResponse('', [
                'http_code' => $status,
                'response_headers' => $status === 200 ? ['content-length: 6'] : [],
            ]),
            array_values($statuses),
        )), 'http://files.test', 'secret');
    }
}
