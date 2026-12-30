<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Uuid;

/** A new id, by chance (version 4). */
final readonly class RandomUuid
{
    public static function next(): Uuid
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return Uuid::fromTrusted(implode('-', [
            bin2hex(substr($bytes, 0, 4)),
            bin2hex(substr($bytes, 4, 2)),
            bin2hex(substr($bytes, 6, 2)),
            bin2hex(substr($bytes, 8, 2)),
            bin2hex(substr($bytes, 10)),
        ]));
    }
}
