<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Application\OpenSharedFile\Data\SharedFile;
use App\Application\OpenSharedFile\Data\SharedFileQuery;
use App\Application\OpenSharedFile\OpenSharedFile;
use App\Domain\NoSuchTrip;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /trip/{address}/files/{name}: a GPX file of the plan of a shared trip. It is reached from outside. */
final readonly class SharedFileEndpoint
{
    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Shared file endpoint')
            ->pipe(Route::get('/trip/{address}/files/{name}'))
            ->pipe(static fn (Matched $matched): SharedFileQuery => new SharedFileQuery(
                $matched->params['address'],
                $matched->params['name'],
            ))
            ->pipe(OpenSharedFile::class)
            ->pipe(fn (SharedFile $file): ResponseInterface => $this->answer->with(
                $this->respond->text(200, $file->bytes),
                'application/gpx+xml',
                'private, max-age=3600',
            ))
            ->pipeError(fn (NoSuchTrip $none): ResponseInterface => $this->answer->none());
    }
}
