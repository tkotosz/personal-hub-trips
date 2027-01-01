<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Infrastructure\Json;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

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
        return self::read($this->start($query, $variables));
    }

    /**
     * Questions that go out now and are waited for later. The HTTP client sends as many at the same time as it has
     * connections for.
     *
     * @param list<array{string, array<string, string|list<string>|null>}> $questions each a query and its variables
     */
    public function begin(array $questions): StartedQuestions
    {
        return new StartedQuestions(
            array_map(fn (array $question): ResponseInterface => $this->start(...$question), $questions),
            self::read(...),
        );
    }

    /**
     * Several questions, some of them at the same time: each is waited for by someone who looks at a page.
     *
     * @param list<array{string, array<string, string|list<string>|null>}> $questions each a query and its variables
     * @param positive-int $atOnce
     * @return list<Json|RuntimeException> the data of each, or why there is none, in the same order
     */
    public function askEach(array $questions, int $atOnce): array
    {
        $answers = [];
        foreach (array_chunk($questions, $atOnce) as $some) {
            // a request goes out when it is made; the answers are waited for after all of them went
            $started = array_map(fn (array $question): ResponseInterface => $this->start(...$question), $some);
            foreach ($started as $response) {
                try {
                    $answers[] = self::read($response);
                } catch (RuntimeException $exception) {
                    $answers[] = $exception;
                }
            }
        }

        return $answers;
    }

    /** @param array<string, string|list<string>|null> $variables */
    private function start(string $query, array $variables): ResponseInterface
    {
        try {
            return $this->http->request('POST', $this->url, [
                'headers' => ['authorization' => "Bearer $this->token"],
                'json' => ['query' => $query, ...($variables === [] ? [] : ['variables' => $variables])],
                'timeout' => self::SECONDS,
            ]);
        } catch (ExceptionInterface $exception) {
            throw self::silent($exception);
        }
    }

    private static function read(ResponseInterface $response): Json
    {
        try {
            $answer = $response->toArray();
        } catch (ExceptionInterface $exception) {
            throw self::silent($exception);
        }
        if (isset($answer['errors'])) {
            throw new RuntimeException('The service answered with an error');
        }

        return Json::object($answer['data'] ?? null);
    }

    private static function silent(ExceptionInterface $exception): RuntimeException
    {
        return new RuntimeException('The service does not answer: ' . $exception->getMessage(), 0, $exception);
    }
}
