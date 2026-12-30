<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Application\OpenSharedTrip\OpenSharedTrip;
use App\Domain\NoSuchTrip;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /trip/{address}/data: what a guest's page shows, as JSON. One of the two routes that are reached from outside. */
final readonly class SharedTripEndpoint
{
    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Shared trip endpoint')
            ->pipe(Route::get('/trip/{address}/data'))
            ->pipe(static fn (Matched $matched): SharedTripQuery => new SharedTripQuery(
                $matched->params['address'],
            ))
            ->pipe(OpenSharedTrip::class)
            ->pipe(fn (SharedContent $content): ResponseInterface => $this->answer->with(
                $this->respond->text(200, $content->json),
                'application/json',
                // asked for again each time: it ends when the owner stops sharing
                'no-store',
            ))
            ->pipeError(fn (NoSuchTrip $none): ResponseInterface => $this->answer->none());
    }
}
