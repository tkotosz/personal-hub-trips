<?php

declare(strict_types=1);

namespace App\Application\OpenSharedPicture\Data;

final readonly class SharedPictureQuery
{
    public function __construct(public string $address, public string $name)
    {
    }
}
