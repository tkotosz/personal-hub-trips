<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;
use function Safe\preg_replace;

/** What a trip, a trail or the page of a lake is called in its address on the owner's site: lantern-way-2026. */
final readonly class Slug
{
    private const int LONGEST = 80;
    /** Room for a hyphen and a year, and for a hyphen and a number. */
    private const int LONGEST_NAME = 70;
    /** The letters of names in the Latin alphabet, by the plain ones they are written with. */
    private const array PLAIN = [
        'a' => 'àáâãäåāăąǎ', 'ae' => 'æ', 'c' => 'çćĉċč', 'd' => 'ďđð', 'e' => 'èéêëēĕėęě', 'g' => 'ĝğġģ',
        'h' => 'ĥħ', 'i' => 'ìíîïĩīĭįıǐ', 'j' => 'ĵ', 'k' => 'ķ', 'l' => 'ĺļľŀł', 'n' => 'ñńņň',
        'o' => 'òóôõöøōŏőǒ', 'oe' => 'œ', 'r' => 'ŕŗř', 's' => 'śŝşšș', 'ss' => 'ß', 't' => 'ţťŧț', 'th' => 'þ',
        'u' => 'ùúûüũūŭůűųǔ', 'w' => 'ŵ', 'y' => 'ýÿŷ', 'z' => 'źżž',
    ];

    private function __construct(private string $slug)
    {
    }

    public static function from(string $slug): self|InvalidValue
    {
        return strlen($slug) <= self::LONGEST && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $slug) === 1
            ? new self($slug)
            : new InvalidValue('slug', 'INVALID_SLUG', sprintf(
                'An address has small letters, digits and single hyphens between them, at most %d.',
                self::LONGEST,
            ));
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $slug): self
    {
        $valid = self::from($slug);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored slug \"$slug\" is not one");
    }

    /**
     * The name in plain letters, and the year it began unless the name has it.
     *
     * @param ?Day $first null: it has not begun, or it is a lake, which goes on year after year
     * @param string $otherwise what it is called when its name has no plain letters
     */
    public static function suggested(string $name, ?Day $first, string $otherwise): self
    {
        $plain = self::cut(self::plain($name), self::LONGEST_NAME);
        $slug = $plain === '' ? $otherwise : $plain;
        $year = $first === null ? '' : substr($first->asString(), 0, 4);

        return new self($year === '' || str_contains($slug, $year) ? $slug : "$slug-$year");
    }

    /** Another one like it, for when it is another's: lantern-way-2026-2. */
    public function numbered(int $number): self
    {
        return new self(self::cut($this->slug, self::LONGEST - strlen("-$number")) . "-$number");
    }

    public function asString(): string
    {
        return $this->slug;
    }

    public function equals(self $other): bool
    {
        return $this->slug === $other->slug;
    }

    private static function plain(string $name): string
    {
        $letters = [];
        foreach (self::PLAIN as $plain => $accented) {
            foreach (mb_str_split($accented) as $letter) {
                $letters[$letter] = $plain;
            }
        }
        // an accent may be a character of its own after its letter; an apostrophe does not end a word
        $name = preg_replace('/[\p{Mn}\'’]+/u', '', mb_strtolower($name));

        return trim(preg_replace('/[^a-z0-9]+/', '-', strtr($name, $letters)), '-');
    }

    private static function cut(string $slug, int $longest): string
    {
        return rtrim(substr($slug, 0, $longest), '-');
    }
}
