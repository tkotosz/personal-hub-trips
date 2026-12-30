<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_replace;

/** Something the owner wrote about a trip, a day or a photo. Empty when they wrote nothing. */
final readonly class Words
{
    private const int LONGEST = 5000;
    private const int LONGEST_LINE = 200;

    private function __construct(private string $words)
    {
    }

    public static function none(): self
    {
        return new self('');
    }

    /** A text of several lines. */
    public static function from(string $words, string $field): self|InvalidValue
    {
        return self::upTo(self::LONGEST, $words, $field);
    }

    /** A title, or what stands under a photo. */
    public static function line(string $words, string $field): self|InvalidValue
    {
        return self::upTo(self::LONGEST_LINE, preg_replace('/\s+/u', ' ', $words), $field);
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $words): self
    {
        $valid = self::from($words, 'words');

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored text is not one');
    }

    public function isNone(): bool
    {
        return $this->words === '';
    }

    public function asString(): string
    {
        return $this->words;
    }

    public function orNull(): ?string
    {
        return $this->isNone() ? null : $this->words;
    }

    private static function upTo(int $longest, string $words, string $field): self|InvalidValue
    {
        $words = trim($words);

        return mb_strlen($words) <= $longest
            ? new self($words)
            : new InvalidValue($field, 'TOO_LONG', sprintf('It has at most %d characters.', $longest));
    }
}
