<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Hub\Subgraph;
use App\Infrastructure\Json;
use LogicException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;
use function Safe\json_encode;

/** Another service of the platform: it gives the answers it was made with, one after the other, and knows what it was asked. */
final class FakeService
{
    /** @var list<array<mixed>> the requests' options */
    private array $asked = [];
    /** @var array<array-key, array<string, mixed>> */
    private array $answers;

    /** @param array<string, mixed> ...$answers */
    public function __construct(array ...$answers)
    {
        $this->answers = $answers;
    }

    public static function answering(MockResponse $answer): Subgraph
    {
        return new Subgraph(new MockHttpClient($answer), 'http://service.test', 'secret');
    }

    public function subgraph(): Subgraph
    {
        return new Subgraph(
            new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
                $this->asked[] = $options;
                $answer = array_shift($this->answers) ?? throw new LogicException('It was asked once too often');

                return new MockResponse(json_encode(['data' => $answer]));
            }),
            'http://service.test',
            'secret',
        );
    }

    public function timesAsked(): int
    {
        return count($this->asked);
    }

    public function query(int $request): string
    {
        return Json::object($this->body($request))->text('query');
    }

    public function variables(int $request): mixed
    {
        $body = $this->body($request);

        return is_array($body) ? $body['variables'] ?? null : null;
    }

    public function headers(int $request): string
    {
        return json_encode($this->asked[$request]['headers'] ?? null);
    }

    private function body(int $request): mixed
    {
        $body = $this->asked[$request]['body'] ?? null;

        return json_decode(is_string($body) ? $body : '', true);
    }
}
