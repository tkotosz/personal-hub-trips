<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\base64_decode;

/** A picture on the owner's site. */
final readonly class PublicPicture
{
    /**
     * @param string $thumbnail WebP in Base64
     * @param ?string $file the large one in the hub's files; null until it is made
     * @param ?string $clip that of a video; null until it is made, and for a photo
     */
    public function __construct(public string $thumbnail, public ?string $file, public ?string $clip = null)
    {
    }

    public function smallBytes(): string
    {
        return base64_decode($this->thumbnail, true);
    }
}
