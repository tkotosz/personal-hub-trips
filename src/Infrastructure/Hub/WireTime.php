<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** How the platform's services write a time. */
final readonly class WireTime
{
    public static function write(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function read(string $time): DateTimeImmutable
    {
        try {
            return new SafeDateTimeImmutable($time);
        } catch (Exception $exception) {
            throw new RuntimeException("\"$time\" is no time", 0, $exception);
        }
    }
}
