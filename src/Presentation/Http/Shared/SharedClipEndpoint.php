<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Application\OpenSharedClip\Data\SharedClipQuery;
use App\Application\OpenSharedClip\OpenSharedClip;
use App\Domain\ClipPart;
use App\Domain\NoSuchTrip;
use App\Domain\PastItsEnd;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /trip/{address}/photos/{name}/clip: a video of a shared trip, to be played. It is reached from outside. */
final readonly class SharedClipEndpoint
{
    public function __construct(private ClipAnswer $clip, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Shared clip endpoint')
            ->pipe(Route::get('/trip/{address}/photos/{name}/clip'))
            ->pipe(static fn (Matched $matched): SharedClipQuery => new SharedClipQuery(
                $matched->params['address'],
                $matched->params['name'],
                ClipAnswer::rangeOf($matched->request),
                ClipAnswer::hasBytes($matched->request),
            ))
            ->pipe(OpenSharedClip::class)
            ->pipe(fn (ClipPart $part): ResponseInterface => $this->clip->with($part, 'private, max-age=3600'))
            ->pipeError(fn (PastItsEnd $end): ResponseInterface => $this->clip->pastItsEnd($end))
            ->pipeError(fn (NoSuchTrip $none): ResponseInterface => $this->answer->none());
    }
}
