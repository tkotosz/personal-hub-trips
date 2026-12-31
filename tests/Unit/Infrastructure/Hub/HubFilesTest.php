<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\FileNotForUs;
use App\Domain\SourceUnavailable;
use App\Infrastructure\Hub\HubFiles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The large pictures read from the service files. */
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

    private static function answering(int $status): HubFiles
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => $status]));

        return new HubFiles($http, 'http://files.test', 'secret');
    }
}
