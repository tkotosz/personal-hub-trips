<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\FileNotForUs;
use App\Domain\Files;
use App\Domain\SourceUnavailable;
use App\Infrastructure\Json;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** The files of the platform's service `files`. */
final readonly class HubFiles implements Files
{
    private const int SECONDS = 30;

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    public function read(string $file): ?string
    {
        return $this->ask('GET', $file)?->getContent();
    }

    public function nameOf(string $file): ?string
    {
        $path = $this->ask('HEAD', $file)?->getHeaders()['x-file-path'][0] ?? null;

        return $path === null ? null : rawurldecode(basename($path));
    }

    public function put(string $path, string $bytes, string $mediaType): ?string
    {
        $url = "$this->url/files/" . implode('/', array_map(rawurlencode(...), explode('/', $path)));
        try {
            $response = $this->http->request('PUT', $url, [
                'headers' => [
                    'authorization' => "Bearer $this->token",
                    'content-type' => $mediaType,
                    'if-none-match' => '*',
                ],
                'body' => $bytes,
                'timeout' => self::SECONDS,
            ]);

            return match ($response->getStatusCode()) {
                200, 201 => Json::object($response->toArray())->text('id'),
                412 => $this->sameAt($url, $bytes),
                default => throw new RuntimeException("It answered HTTP {$response->getStatusCode()}"),
            };
        } catch (ExceptionInterface $exception) {
            // not what it says: that is logged, and has the address with the name of the file, often that of a place
            throw new SourceUnavailable('The service files did not keep the file: ' . $exception::class);
        } catch (RuntimeException $exception) {
            throw new SourceUnavailable('The service files did not keep the file.', $exception);
        }
    }

    /** @return ?string the id of the file there when it is the same */
    private function sameAt(string $url, string $bytes): ?string
    {
        $headers = $this->http->request('HEAD', $url, [
            'headers' => ['authorization' => "Bearer $this->token"],
            'timeout' => self::SECONDS,
        ])->getHeaders();

        return ($headers['etag'][0] ?? '') === '"' . hash('sha256', $bytes) . '"'
            ? $headers['x-file-id'][0] ?? null
            : null;
    }

    /** @return ?ResponseInterface null when there is no such file */
    private function ask(string $method, string $file): ?ResponseInterface
    {
        try {
            $response = $this->http->request($method, "$this->url/ids/" . rawurlencode($file), [
                'headers' => ['authorization' => "Bearer $this->token"],
                'timeout' => self::SECONDS,
            ]);
            // all of it, here: a connection that breaks later is caught too
            $response->getContent(false);

            return match ($response->getStatusCode()) {
                200 => $response,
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
