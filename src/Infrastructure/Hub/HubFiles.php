<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\FileNotForUs;
use App\Domain\Files;
use App\Domain\SourceUnavailable;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The large pictures from the platform's service `files`. */
final readonly class HubFiles implements Files
{
    private const int SECONDS = 30;

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    public function read(string $file): ?string
    {
        try {
            $response = $this->http->request('GET', "$this->url/ids/" . rawurlencode($file), [
                'headers' => ['authorization' => "Bearer $this->token"],
                'timeout' => self::SECONDS,
            ]);

            return match ($response->getStatusCode()) {
                200 => $response->getContent(),
                404 => null,
                403 => throw new FileNotForUs(),
                default => throw new RuntimeException("It answered HTTP {$response->getStatusCode()}"),
            };
        } catch (FileNotForUs $exception) {
            throw $exception;
        } catch (ExceptionInterface | RuntimeException $exception) {
            throw new SourceUnavailable('The service files did not answer as expected.', $exception);
        }
    }
}
