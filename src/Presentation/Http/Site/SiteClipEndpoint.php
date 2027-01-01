<?php

declare(strict_types=1);

namespace App\Presentation\Http\Site;

use App\Application\OpenPublicClip\Data\PublicClipQuery;
use App\Application\OpenPublicClip\OpenPublicClip;
use App\Domain\ClipPart;
use App\Domain\NoSuchPage;
use App\Domain\PastItsEnd;
use App\Presentation\Http\Shared\ClipAnswer;
use App\Presentation\Http\Shared\GuestAnswer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /pictures/{name}/clip: a video of the owner's site, to be played. Kept as long as its picture is. */
final readonly class SiteClipEndpoint
{
    public function __construct(private ClipAnswer $clip, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Site clip endpoint')
            ->pipe(Route::get('/pictures/{name}/clip'))
            ->pipe(static fn (Matched $matched): PublicClipQuery => new PublicClipQuery(
                $matched->params['name'],
                ClipAnswer::rangeOf($matched->request),
                ClipAnswer::hasBytes($matched->request),
            ))
            ->pipe(OpenPublicClip::class)
            // it may be found by a search, unlike what is shared with guests
            ->pipe(fn (ClipPart $part): ResponseInterface => $this->clip->with($part, 'public, max-age=300')
                ->withoutHeader('x-robots-tag'))
            ->pipeError(fn (PastItsEnd $end): ResponseInterface => $this->clip->pastItsEnd($end))
            ->pipeError(fn (NoSuchPage $none): ResponseInterface => $this->answer->none());
    }
}
