<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Presentation\Http\GraphQL\PublicGraphQLEndpoint;
use App\Presentation\Http\Operations\HealthEndpoint;
use App\Presentation\Http\Operations\MetricsEndpoint;
use App\Presentation\Http\Shared\SharedClipEndpoint;
use App\Presentation\Http\Shared\SharedFileEndpoint;
use App\Presentation\Http\Shared\SharedPictureEndpoint;
use App\Presentation\Http\Shared\SharedSightsEndpoint;
use App\Presentation\Http\Shared\SharedTripEndpoint;
use App\Presentation\Http\Site\SiteClipEndpoint;
use App\Presentation\Http\Site\SitePictureEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/**
 * The service over HTTP. On the platform's network only: its GraphQL subgraphs (the public one is read through
 * gateway-public) and the contract's operations endpoints. From outside too, the only routes the proxy passes on: what
 * guests of a shared trip get (`Shared/`) and the pictures and clips of the owner's site (`Site/`). Then a request no
 * route takes (404), and an exception (500).
 */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'trips')
            ->pipe(Pipeline::choose(
                AdminGraphQLEndpoint::class,
                PublicGraphQLEndpoint::class,
                HealthEndpoint::class,
                MetricsEndpoint::class,
                SharedTripEndpoint::class,
                SharedSightsEndpoint::class,
                SharedFileEndpoint::class,
                SharedPictureEndpoint::class,
                SharedClipEndpoint::class,
                // before the pictures: their route takes any last part
                SiteClipEndpoint::class,
                SitePictureEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
