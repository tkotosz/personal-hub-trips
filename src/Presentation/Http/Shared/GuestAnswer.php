<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** What every answer to a guest has in common: it is for the page alone, never shown by itself or found by a search. */
final readonly class GuestAnswer
{
    public function __construct(private Respond $respond)
    {
    }

    public function with(ResponseInterface $response, string $type, string $cache): ResponseInterface
    {
        return $response
            ->withHeader('content-type', $type)
            ->withHeader('cache-control', $cache)
            ->withHeader('x-robots-tag', 'noindex')
            ->withHeader('x-content-type-options', 'nosniff')
            ->withHeader('referrer-policy', 'no-referrer')
            ->withHeader('content-security-policy', "default-src 'none'; frame-ancestors 'none'; sandbox")
            ->withHeader('cross-origin-resource-policy', 'same-origin');
    }

    /** The same for an address that was never one, one that is no longer shared, and a photo that is not on the page. */
    public function none(): ResponseInterface
    {
        return $this->with($this->respond->text(404, 'Not found'), 'text/plain; charset=utf-8', 'no-store');
    }
}
