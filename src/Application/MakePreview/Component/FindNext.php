<?php

declare(strict_types=1);

namespace App\Application\MakePreview\Component;

use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Error\NothingToMake;
use App\Domain\Cover;
use App\Domain\Previews;
use Psr\Clock\ClockInterface;

final readonly class FindNext
{
    public function __construct(private Previews $previews, private ClockInterface $clock)
    {
    }

    public function __invoke(NextPreview $command): Cover|NothingToMake
    {
        $now = $this->clock->now();

        // one that could not be made is tried again after ten minutes: the service files may have been down
        return $this->previews->next($now->modify('-10 minutes'), $now) ?? new NothingToMake();
    }
}
