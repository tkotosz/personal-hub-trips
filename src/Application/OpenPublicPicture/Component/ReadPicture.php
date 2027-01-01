<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Component;

use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Domain\Files;
use App\Domain\NoSuchPage;
use App\Domain\PublicPages;
use App\Domain\PublicPicture;

final readonly class ReadPicture
{
    public function __construct(private PublicPages $pages, private Files $files)
    {
    }

    public function __invoke(PublicPictureQuery $query): OpenedPicture|NoSuchPage
    {
        if ($query->size === 'preview') {
            $jpeg = $this->pages->preview($query->name);

            return $jpeg === null ? new NoSuchPage() : new OpenedPicture($jpeg, 'image/jpeg');
        }
        $picture = $this->pages->picture($query->name);
        $bytes = match ($query->size) {
            'small' => $picture?->smallBytes(),
            'large' => $this->large($picture),
            default => null,
        };

        return $bytes === null ? new NoSuchPage() : new OpenedPicture($bytes);
    }

    private function large(?PublicPicture $picture): ?string
    {
        return $picture?->file === null ? null : $this->files->read($picture->file);
    }
}
