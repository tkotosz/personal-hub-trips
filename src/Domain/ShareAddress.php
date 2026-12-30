<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/** What makes the address of a shared trip: nobody can guess it, so whoever has it was given it. */
final readonly class ShareAddress
{
    private function __construct(private string $address)
    {
    }

    public static function from(string $address): self|NoSuchTrip
    {
        return preg_match('/^[A-Za-z0-9_-]{22}$/D', $address) === 1 ? new self($address) : new NoSuchTrip();
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $address): self
    {
        $valid = self::from($address);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored address is not one');
    }

    public function asString(): string
    {
        return $this->address;
    }

    public function equals(self $other): bool
    {
        return $this->address === $other->address;
    }
}
