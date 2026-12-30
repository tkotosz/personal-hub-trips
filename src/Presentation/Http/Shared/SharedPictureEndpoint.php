<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shared;

use App\Application\OpenSharedPicture\Data\SharedPicture;
use App\Application\OpenSharedPicture\Data\SharedPictureQuery;
use App\Application\OpenSharedPicture\OpenSharedPicture;
use App\Domain\NoSuchTrip;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /trip/{address}/photos/{name}: a photo of a shared trip, large. The other route that is reached from outside. */
final readonly class SharedPictureEndpoint
{
    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Shared picture endpoint')
            ->pipe(Route::get('/trip/{address}/photos/{name}'))
            ->pipe(static fn (Matched $matched): SharedPictureQuery => new SharedPictureQuery(
                $matched->params['address'],
                $matched->params['name'],
            ))
            ->pipe(OpenSharedPicture::class)
            ->pipe(fn (SharedPicture $picture): ResponseInterface => $this->answer->with(
                $this->respond->text(200, $picture->bytes),
                'image/webp',
                'private, max-age=3600',
            ))
            ->pipeError(fn (NoSuchTrip $none): ResponseInterface => $this->answer->none());
    }
}
