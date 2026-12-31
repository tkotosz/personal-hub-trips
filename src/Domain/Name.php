<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What a trip, a trail or a stage of one is called. */
final readonly class Name
{
    private const int LONGEST = 120;

    private function __construct(private string $name)
    {
    }

    public static function from(string $name): self|InvalidValue
    {
        $name = trim($name);

        return $name !== '' && mb_strlen($name) <= self::LONGEST
            ? new self($name)
            : new InvalidValue('name', 'INVALID', sprintf('A name has 1 to %d characters.', self::LONGEST));
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $name): self
    {
        $valid = self::from($name);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored name is not one');
    }

    public function asString(): string
    {
        return $this->name;
    }
}
