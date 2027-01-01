<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\FileNotForUs;
use App\Domain\SourceUnavailable;
use App\Infrastructure\Hub\HubFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Files read from the service files, and put there. */
final class HubFilesTest extends TestCase
{
    public function testAPicture(): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked) {
            $asked = "$method $url " . json_encode($options['headers']);

            return new MockResponse('bytes');
        });

        self::assertSame('bytes', new HubFiles($http, 'http://files.test', 'secret')->read('f1'));
        self::assertStringStartsWith('GET http://files.test/ids/f1 ', $asked);
        self::assertStringContainsString('Bearer secret', $asked);
    }

    public function testOneThatIsGone(): void
    {
        self::assertNull(self::answering(404)->read('f1'));
    }

    public function testOneOfAnotherService(): void
    {
        $this->expectException(FileNotForUs::class);

        self::answering(403)->read('f1');
    }

    public function testAServiceThatIsDown(): void
    {
        $this->expectException(SourceUnavailable::class);

        self::answering(502)->read('f1');
    }

    public function testItsName(): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url) use (&$asked) {
            $asked = "$method $url";

            return new MockResponse('', ['response_headers' => ['x-file-path' => 'trips/x/To%20the%20mill.gpx']]);
        });

        self::assertSame('To the mill.gpx', new HubFiles($http, 'http://files.test', 'secret')->nameOf('f1'));
        self::assertSame('HEAD http://files.test/ids/f1', $asked);
        self::assertNull(self::answering(404)->nameOf('f1'));
    }

    public function testANewFile(): void
    {
        $asked = [];
        $headers = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $sent) use (&$asked, &$headers) {
            $asked = ["$method $url", $sent['body']];
            $headers = json_encode($sent['headers']);

            return new MockResponse('{"id": "f1"}', ['http_code' => 201]);
        });

        $id = new HubFiles($http, 'http://files.test', 'secret')
            ->put('trips/x/To the mill.gpx', "<gpx/>\n", 'application/gpx+xml');

        self::assertSame('f1', $id);
        self::assertSame(
            ['PUT http://files.test/files/trips/x/To%20the%20mill.gpx', "<gpx/>\n"],
            $asked,
        );
        self::assertStringContainsString('gpx+xml', $headers);
        self::assertStringContainsString('if-none-match: *', $headers);
        self::assertStringContainsString('Bearer secret', $headers);
    }

    public function testAFileThatIsThereAlreadyIsNotReplaced(): void
    {
        $asked = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            $asked[] = "$method $url";

            return $method === 'PUT' ? new MockResponse('{}', ['http_code' => 412]) : new MockResponse('', [
                'response_headers' => ['etag' => '"' . hash('sha256', '<gpx/>') . '"', 'x-file-id' => 'f1'],
            ]);
        });
        $files = new HubFiles($http, 'http://files.test', 'secret');

        self::assertSame('f1', $files->put('trips/x/a mill.gpx', '<gpx/>', 'application/gpx+xml'), 'it is the same');
        self::assertNull($files->put('trips/x/a mill.gpx', '<gpx></gpx>', 'application/gpx+xml'), 'it is another');
        $url = 'http://files.test/files/trips/x/a%20mill.gpx';
        self::assertSame(["PUT $url", "HEAD $url", "PUT $url", "HEAD $url"], $asked);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function notKept(): iterable
    {
        yield 'refused' => [new MockResponse('{"error": "forbidden"}', ['http_code' => 403])];
        yield 'no room' => [new MockResponse('', ['http_code' => 507])];
        yield 'no answer' => [new MockResponse('', ['error' => 'Timeout for "http://files.test/a%20mill.gpx"'])];
        yield 'no JSON' => [new MockResponse('<html>', ['http_code' => 201])];
        yield 'no id' => [new MockResponse('{}', ['http_code' => 201])];
    }

    /** The name of a file is often that of a place, and what is thrown goes into the log. */
    #[DataProvider('notKept')]
    public function testWhyAFileIsNotKeptIsSaidWithoutItsName(MockResponse $answer): void
    {
        try {
            new HubFiles(new MockHttpClient($answer), 'http://files.test', 'secret')
                ->put('trips/x/a mill.gpx', '<gpx/>', 'application/gpx+xml');
            self::fail('It was kept');
        } catch (SourceUnavailable $exception) {
            for ($one = $exception; $one !== null; $one = $one->getPrevious()) {
                self::assertStringNotContainsString('mill', $one->getMessage());
            }
        }
    }

    private static function answering(int $status): HubFiles
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => $status]));

        return new HubFiles($http, 'http://files.test', 'secret');
    }
}
