<?php

declare(strict_types=1);

namespace App\Application\OpenSharedFile\Component;

use App\Application\GarminFiles;
use App\Application\GuestPlan;
use App\Application\OpenSharedFile\Data\SharedFile;
use App\Application\OpenSharedFile\Data\SharedFileQuery;
use App\Domain\Files;
use App\Domain\NoSuchTrip;
use App\Domain\ShareAddress;
use App\Domain\Shares;

final readonly class ReadFile
{
    public function __construct(private Shares $shares, private Files $files, private GarminFiles $garmin)
    {
    }

    public function __invoke(SharedFileQuery $query): SharedFile|NoSuchTrip
    {
        $address = ShareAddress::from($query->address);
        $file = $address instanceof ShareAddress ? $this->shares->fileAt($address, $query->name) : null;
        $bytes = match (true) {
            $file === null => null,
            str_starts_with($file, GuestPlan::FOR_GARMIN)
                => $this->garmin->of(substr($file, strlen(GuestPlan::FOR_GARMIN))),
            default => $this->files->read($file),
        };

        return $bytes === null ? new NoSuchTrip() : new SharedFile($bytes);
    }
}
