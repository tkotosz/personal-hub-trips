<?php

declare(strict_types=1);

namespace App\Presentation\Http\Site;

use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Domain\NoSuchPage;
use App\Presentation\Http\Shared\GuestAnswer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /pictures/{name}/{size}: a picture of the owner's site, small or large, or the preview of a page. Reached from
 * outside. Browsers and the proxy keep it for five minutes at most: what the owner takes away is gone everywhere then.
 */
final readonly class SitePictureEndpoint
{
    public function __construct(private Respond $respond, private GuestAnswer $answer)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Site picture endpoint')
            ->pipe(Route::get('/pictures/{name}/{size}'))
            ->pipe(static fn (Matched $matched): PublicPictureQuery => new PublicPictureQuery(
                $matched->params['name'],
                $matched->params['size'],
            ))
            ->pipe(OpenPublicPicture::class)
            ->pipe($this->shown(...))
            ->pipeError(fn (NoSuchPage $none): ResponseInterface => $this->answer->none());
    }

    private function shown(OpenedPicture $picture): ResponseInterface
    {
        // it may be found by a search, unlike what is shared with guests
        $answer = $this->answer->with(
            $this->respond->text(200, $picture->bytes),
            $picture->type,
            'public, max-age=300',
        )->withoutHeader('x-robots-tag');

        // only a preview is a JPEG: other sites show it beside a link, the others are for the owner's site alone
        return $picture->type === 'image/jpeg'
            ? $answer->withHeader('cross-origin-resource-policy', 'cross-origin')
            : $answer;
    }
}
