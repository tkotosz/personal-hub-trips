<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\ClipPart;
use App\Domain\ClipRange;
use App\Domain\Clips;
use App\Domain\FileNotForUs;
use App\Domain\PastItsEnd;
use App\Domain\SourceUnavailable;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** The clips from the platform's service `files`. */
final readonly class HubClips implements Clips
{
    /**
     * How much is read at once. Each piece is taken whole before it is sent on, so a slow player never keeps the
     * service `files` waiting, and no more than that is in memory.
     */
    private const int PIECE = 512 * 1024;
    private const int SECONDS = 30;
    /** A clip `files` has no copy of at hand it first takes from Google Drive, all of it, and sends nothing meanwhile. */
    private const int SECONDS_FOR_BYTES = 120;

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    public function open(string $file, ?ClipRange $range, bool $withBytes): ClipPart|PastItsEnd|null
    {
        $size = $this->ask('HEAD', $file, self::SECONDS, [], static fn (ResponseInterface $response): ?int
            => match ($response->getStatusCode()) {
                200 => (int) ($response->getHeaders()['content-length'][0]
                    ?? throw new RuntimeException('It does not say how large the file is')),
                404 => null,
                403 => throw new FileNotForUs(),
                default => throw new RuntimeException("It answered HTTP {$response->getStatusCode()}"),
            });
        if ($size === null) {
            return null;
        }
        $within = $range === null ? [0, $size - 1] : $range->within($size);
        if ($within === null) {
            return new PastItsEnd($size);
        }
        [$first, $last] = $within;

        return new ClipPart(
            $range === null ? null : $first,
            $last - $first + 1,
            $size,
            $withBytes ? $this->bytes($file, $first, $last) : [],
        );
    }

    /**
     * When the service breaks off this throws, after the answer began: whoever gets it sees that it is too short.
     *
     * @return iterable<string>
     */
    private function bytes(string $file, int $first, int $last): iterable
    {
        for ($from = $first; $from <= $last; $from += self::PIECE) {
            $range = ['range' => sprintf('bytes=%d-%d', $from, min($from + self::PIECE - 1, $last))];

            yield $this->ask(
                'GET',
                $file,
                self::SECONDS_FOR_BYTES,
                $range,
                static fn (ResponseInterface $response): string => $response->getStatusCode() === 206
                    ? $response->getContent()
                    : throw new RuntimeException("It answered a part with HTTP {$response->getStatusCode()}"),
            );
        }
    }

    /**
     * @template T
     * @param int $seconds how long it may send nothing
     * @param array<string, string> $headers
     * @param callable(ResponseInterface): T $read
     * @return T
     */
    private function ask(string $method, string $file, int $seconds, array $headers, callable $read): mixed
    {
        try {
            return $read($this->http->request($method, "$this->url/ids/" . rawurlencode($file), [
                'headers' => ['authorization' => "Bearer $this->token", ...$headers],
                'timeout' => $seconds,
            ]));
        } catch (FileNotForUs $exception) {
            throw $exception;
        } catch (ExceptionInterface | RuntimeException $exception) {
            throw new SourceUnavailable('The service files did not answer as expected.', $exception);
        }
    }
}
