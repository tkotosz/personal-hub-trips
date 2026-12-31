<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The identity of a trip or a trail. The store makes them (`Trips::nextId()`). */
final readonly class Uuid
{
    private const array GROUPS = [8, 4, 4, 4, 12];

    private function __construct(private string $id)
    {
    }

    public static function from(string $id, string $field = 'id'): self|InvalidValue
    {
        $id = strtolower($id);
        $groups = explode('-', $id);
        $isHexadecimal = strspn($id, '0123456789abcdef-') === strlen($id);

        return $isHexadecimal && array_map(strlen(...), $groups) === self::GROUPS
            ? new self($id)
            : new InvalidValue($field, 'INVALID', 'This is no id.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $id): self
    {
        $valid = self::from($id);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored id \"$id\" is not one");
    }

    public function asString(): string
    {
        return $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
