<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/** The id of an activity or a photo, as the service that has it gave it. */
final readonly class HubId
{
    private const int LONGEST = 100;

    private function __construct(private string $id)
    {
    }

    public static function from(string $id, string $field): self|InvalidValue
    {
        return $id !== '' && strlen($id) <= self::LONGEST && preg_match('/^[A-Za-z0-9._:-]+$/D', $id) === 1
            ? new self($id)
            : new InvalidValue($field, 'INVALID', 'This is no id.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $id): self
    {
        $valid = self::from($id, 'id');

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

    /** @param list<self> $ids */
    public function isIn(array $ids): bool
    {
        return array_any($ids, $this->equals(...));
    }
}
