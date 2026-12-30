<?php

declare(strict_types=1);

namespace App\Application\OpenSharedPicture\Component;

use App\Application\OpenSharedPicture\Data\SharedPicture;
use App\Application\OpenSharedPicture\Data\SharedPictureQuery;
use App\Domain\NoSuchTrip;
use App\Domain\Pictures;
use App\Domain\ShareAddress;
use App\Domain\Shares;

final readonly class ReadPicture
{
    public function __construct(private Shares $shares, private Pictures $pictures)
    {
    }

    public function __invoke(SharedPictureQuery $query): SharedPicture|NoSuchTrip
    {
        $address = ShareAddress::from($query->address);
        $file = $address instanceof ShareAddress ? $this->shares->pictureAt($address, $query->name) : null;
        $bytes = $file === null ? null : $this->pictures->read($file);

        return $bytes === null ? new NoSuchTrip() : new SharedPicture($bytes);
    }
}
