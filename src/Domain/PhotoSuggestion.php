<?php

declare(strict_types=1);

namespace App\Domain;

/** Which photos of a day to show until the owner chooses: a few, spread over the day. */
final readonly class PhotoSuggestion
{
    private const int MOST = 6;
    /** What was taken sooner after the last one mostly shows the same again. */
    private const int SECONDS_APART = 120;

    /**
     * @param list<Photo> $photos of one day, the first one first
     * @return list<HubId>
     */
    public static function from(array $photos): array
    {
        $scenes = [];
        $last = null;
        foreach ($photos as $photo) {
            $time = $photo->takenAt->getTimestamp();
            if (!$photo->isVideo && ($last === null || $time - $last >= self::SECONDS_APART)) {
                $scenes[] = $photo->id;
                $last = $time;
            }
        }
        $count = count($scenes);
        if ($count <= self::MOST) {
            return $scenes;
        }
        $suggested = [];
        for ($i = 0; $i < self::MOST; $i++) {
            $suggested[] = $scenes[intdiv((2 * $i + 1) * $count, 2 * self::MOST)];
        }

        return $suggested;
    }
}
