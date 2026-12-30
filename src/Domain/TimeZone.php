<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeZone;
use RuntimeException;

/** The time zone a trip's days are in, by its name: Europe/London. */
final readonly class TimeZone
{
    /** @param non-empty-string $name */
    private function __construct(private string $name)
    {
    }

    public static function from(string $name): self|InvalidValue
    {
        // the old names too: some browsers still say Asia/Calcutta
        return $name !== '' && in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? new self($name)
            : new InvalidValue('timeZone', 'INVALID', 'A time zone is written as Europe/London.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $name): self
    {
        $valid = self::from($name);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored time zone \"$name\" is not one");
    }

    public function asString(): string
    {
        return $this->name;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function zone(): DateTimeZone
    {
        return new DateTimeZone($this->name);
    }
}
