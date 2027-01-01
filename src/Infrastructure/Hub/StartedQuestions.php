<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Infrastructure\Json;
use Closure;
use RuntimeException;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Questions that are on their way to another service, all at the same time. */
final readonly class StartedQuestions
{
    /**
     * @param list<ResponseInterface> $responses
     * @param Closure(ResponseInterface): Json $read
     */
    public function __construct(private array $responses, private Closure $read)
    {
    }

    /**
     * Waits for all of them.
     *
     * @return list<Json> the data of each, in the order they were asked
     * @throws RuntimeException when the service is down, or answers with an error
     */
    public function answers(): array
    {
        return array_map($this->read, $this->responses);
    }

    /** One nobody waited for, as something else went wrong, would be waited for here, and throw. */
    public function __destruct()
    {
        foreach ($this->responses as $response) {
            $response->cancel();
        }
    }
}
