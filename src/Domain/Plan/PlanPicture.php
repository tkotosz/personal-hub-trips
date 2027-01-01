<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use function Safe\base64_decode;
use function Safe\preg_match;

/** The picture of a sight. */
final readonly class PlanPicture
{
    private const int LARGEST = 100 * 1024;

    private function __construct(
        /** made from what it shows: the same picture has the same name */
        public string $name,
        /** in Base64 */
        public string $webp,
    ) {
    }

    /**
     * Of a sight as it was given: left out, it keeps the one of that name; an empty one takes it away.
     *
     * @param list<array{name: string, picture: ?string}> $kept the sights that are there already
     * @return self|string|null a new one, or the name of the one that is kept
     */
    public static function read(Given $sight, array $kept): self|string|null
    {
        $base64 = $sight->string('picture');
        if ($base64 === null) {
            $name = $sight->line('name');

            return $sight->has('picture')
                ? null
                : array_find($kept, static fn (array $one): bool => $one['name'] === $name)['picture'] ?? null;
        }
        $isBase64 = strlen($base64) % 4 === 0 && preg_match('~^[a-z0-9+/]++={0,2}$~iD', $base64) === 1;
        $webp = $isBase64 ? base64_decode($base64, true) : '';
        if (substr($webp, 0, 4) !== 'RIFF' || substr($webp, 8, 4) !== 'WEBP') {
            $sight->wrong('picture', 'INVALID', 'A picture is WebP in Base64.');

            return null;
        }
        if (strlen($webp) > self::LARGEST) {
            $sight->wrong('picture', 'TOO_LARGE', sprintf('A picture has at most %d KB.', self::LARGEST / 1024));

            return null;
        }

        return new self(substr(hash('sha256', $webp), 0, 32), base64_encode($webp));
    }
}
