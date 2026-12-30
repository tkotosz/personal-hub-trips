<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Infrastructure\Json;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The admin subgraph of another service of the platform, asked with this service's token. */
final readonly class Subgraph
{
    private const int SECONDS = 60;

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    /**
     * @param array<string, string|list<string>|null> $variables
     * @return Json its data
     * @throws RuntimeException when it is down, or answers with an error
     */
    public function ask(string $query, array $variables = []): Json
    {
        try {
            $answer = $this->http->request('POST', $this->url, [
                'headers' => ['authorization' => "Bearer $this->token"],
                'json' => ['query' => $query, ...($variables === [] ? [] : ['variables' => $variables])],
                'timeout' => self::SECONDS,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('The service does not answer: ' . $exception->getMessage(), 0, $exception);
        }
        if (isset($answer['errors'])) {
            throw new RuntimeException('The service answered with an error');
        }

        return Json::object($answer['data'] ?? null);
    }
}
