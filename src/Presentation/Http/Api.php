<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Presentation\Http\Operations\HealthEndpoint;
use App\Presentation\Http\Operations\MetricsEndpoint;
use App\Presentation\Http\Shared\SharedPictureEndpoint;
use App\Presentation\Http\Shared\SharedTripEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/**
 * The service over HTTP. On the platform's network only: its GraphQL subgraph and the contract's
 * operations endpoints. From outside too: what guests of a shared trip get (`Shared/`), the only two
 * routes the proxy passes on. Then a request no route takes (404), and an exception (500).
 */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'trips')
            ->pipe(Pipeline::choose(
                AdminGraphQLEndpoint::class,
                HealthEndpoint::class,
                MetricsEndpoint::class,
                SharedTripEndpoint::class,
                SharedPictureEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
