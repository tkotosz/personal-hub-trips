<?php

declare(strict_types=1);

namespace App\Application\CheckPlans\Data;

final readonly class CheckedPlans
{
    /**
     * @param int $same how many ways are as their files have them
     * @param list<array{trip: string, day: int, way: int, what: string}> $different the others, each with what differs;
     *     the ways of a day are counted from 0: its own, those of its versions, the other ways
     * @param int $without how many ways have a line and no file that says where its places are
     */
    public function __construct(public int $same, public array $different, public int $without)
    {
    }
}
