<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\PreviewMaker;
use RuntimeException;

use function Safe\exec;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/** Previews made with vips, in the service's image: in the web's colors, and without what a camera writes into a photo. */
final readonly class VipsPreviews implements PreviewMaker
{
    /** Tried one after the other until it is small enough: the first one is, but for a picture full of leaves. */
    private const array QUALITIES = [80, 65, 50, 35, 20];

    public function make(string $picture): ?string
    {
        $file = tempnam(sys_get_temp_dir(), 'preview-');
        try {
            file_put_contents($file, $picture);
            foreach (self::QUALITIES as $quality) {
                $jpeg = self::cut($file, $quality);
                if ($jpeg === null || strlen($jpeg) < self::MOST) {
                    return $jpeg;
                }
            }

            return null;
        } finally {
            unlink($file);
        }
    }

    /** Null when vips can't read the file. */
    private static function cut(string $file, int $quality): ?string
    {
        $made = "$file.jpg";
        $command = implode(' ', array_map(escapeshellarg(...), [
            'timeout', '60', 'vips', 'thumbnail', $file, "{$made}[Q=$quality,keep=none]", (string) self::WIDTH,
            '--height', (string) self::HEIGHT, '--crop', 'centre', '--export-profile', 'srgb',
        ]));
        exec("$command 2>/dev/null", $said, $exit);
        if ($exit === 127) {
            throw new RuntimeException('vips is not installed');
        }
        if (!is_file($made)) {
            return null;
        }
        $jpeg = file_get_contents($made);
        unlink($made);

        return $exit === 0 ? $jpeg : null;
    }
}
