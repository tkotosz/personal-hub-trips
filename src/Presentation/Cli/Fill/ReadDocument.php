<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Fill;

use App\Application\FillPlan\Data\PlanToFill;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

final readonly class ReadDocument
{
    public function __construct(private StandardInput $input)
    {
    }

    public function __invoke(FillInput $input): PlanToFill|NoDocument
    {
        try {
            return new PlanToFill(json_decode($this->input->read(), true), $input->trip, $input->again);
        } catch (JsonException) {
            return new NoDocument();
        }
    }
}
