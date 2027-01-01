<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Domain\ClipPart;
use App\Domain\ClipRange;
use App\Domain\PastItsEnd;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;

use function Safe\preg_match;
use function Safe\set_time_limit;

/** How a clip is asked for and answered, for guests and for visitors of the owner's site: in parts, as players do. */
final readonly class ClipAnswer
{
    /**
     * The most one answer to a player holds: it asks for the next part by itself. An answer keeps one of the server's
     * few threads until it is sent, and a player that was paused takes nothing. This much is sent all the same: it fits
     * into the connection's own buffers.
     */
    public const int PART = 512 * 1024;

    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** What a player asks for; null: all of it, also for a header this service does not know. */
    public static function rangeOf(ServerRequestInterface $request): ?ClipRange
    {
        // If-Range: only while the clip is the one it knows, and no answer here says which one it is
        if ($request->hasHeader('if-range') || !self::hasBytes($request)) {
            return null;
        }
        preg_match(
            '/^bytes=(?:(\d{1,18})-(\d{1,18})?|-(\d{1,18}))$/D',
            $request->getHeaderLine('range'),
            $asked,
            PREG_UNMATCHED_AS_NULL,
        );
        if (isset($asked[3])) {
            return new ClipRange(null, (int) $asked[3]);
        }
        if (!isset($asked[1])) {
            return null;
        }
        $first = (int) $asked[1];
        $last = $first + self::PART - 1;

        return new ClipRange($first, isset($asked[2]) ? min($last, (int) $asked[2]) : $last);
    }

    /** HEAD asks only how large it is. */
    public static function hasBytes(ServerRequestInterface $request): bool
    {
        return $request->getMethod() !== 'HEAD';
    }

    public function with(ClipPart $part, string $cache): ResponseInterface
    {
        // PHP's limit is for work, and here it would count the time the clip takes to whoever gets it: a download can
        // take long. The server ends one that takes an hour (`Caddyfile`)
        set_time_limit(0);
        $answer = $this->answer
            ->with($this->respond->stream($part->first === null ? 200 : 206, $part->bytes, ''), 'video/mp4', $cache)
            ->withHeader('accept-ranges', 'bytes')
            ->withHeader('content-length', (string) $part->length);

        return $part->first === null ? $answer : $answer->withHeader(
            'content-range',
            sprintf('bytes %d-%d/%d', $part->first, $part->first + $part->length - 1, $part->size),
        );
    }

    public function pastItsEnd(PastItsEnd $end): ResponseInterface
    {
        return $this->answer
            ->with($this->respond->text(416, 'No such part'), 'text/plain; charset=utf-8', 'no-store')
            ->withHeader('accept-ranges', 'bytes')
            ->withHeader('content-range', "bytes */$end->size");
    }
}
