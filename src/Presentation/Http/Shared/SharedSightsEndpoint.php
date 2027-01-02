<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Application\OpenSharedSights\Data\SharedSights;
use App\Application\OpenSharedSights\Data\SharedSightsQuery;
use App\Application\OpenSharedSights\OpenSharedSights;
use App\Domain\NoSuchTrip;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /trip/{address}/sights: the pictures of the sights in the plan of a shared trip, as JSON. Reached from outside. */
final readonly class SharedSightsEndpoint
{
    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Shared sights endpoint')
            ->pipe(Route::get('/trip/{address}/sights'))
            ->pipe(static fn (Matched $matched): SharedSightsQuery => new SharedSightsQuery(
                $matched->params['address'],
            ))
            ->pipe(OpenSharedSights::class)
            ->pipe(fn (SharedSights $sights): ResponseInterface => $this->answer->with(
                $this->respond->text(200, $sights->json),
                'application/json',
                // asked for again each time: it ends when the owner stops sharing
                'no-store',
            ))
            ->pipeError(fn (NoSuchTrip $none): ResponseInterface => $this->answer->none());
    }
}
