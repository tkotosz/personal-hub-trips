<?php

declare(strict_types=1);

namespace App\Infrastructure;

use RuntimeException;

/**
 * Values read out of decoded JSON. What must be there and is not, or is something else, throws: whoever reads
 * a document catches it once and says the document is not one.
 */
final readonly class Json
{
    /** @param array<array-key, mixed> $values */
    private function __construct(private array $values)
    {
    }

    public static function object(mixed $json): self
    {
        return new self(is_array($json) ? $json : throw new RuntimeException('Not a JSON object'));
    }

    public function in(string $name): self
    {
        return self::object($this->values[$name] ?? null);
    }

    /** @return list<self> */
    public function list(string $name): array
    {
        return array_map(self::object(...), array_values($this->in($name)->values));
    }

    /** @return list<?self> a list that says null in place of what is not there */
    public function listWithGaps(string $name): array
    {
        return array_map(
            static fn (mixed $value): ?self => $value === null ? null : self::object($value),
            array_values($this->in($name)->values),
        );
    }

    /** @return list<array<array-key, mixed>> a list of lists, such as points */
    public function rows(string $name): array
    {
        return array_map(
            static fn (mixed $row): array => is_array($row)
                ? $row
                : throw new RuntimeException("$name has something else than rows"),
            array_values($this->in($name)->values),
        );
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function text(string $name): string
    {
        $value = $this->values[$name] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("$name is no text");
    }

    public function number(string $name): float
    {
        $value = $this->values[$name] ?? null;

        return is_int($value) || is_float($value) ? (float) $value : throw new RuntimeException("$name is no number");
    }

    public function isTrue(string $name): bool
    {
        return ($this->values[$name] ?? null) === true;
    }

    /** @return list<float> */
    public function numbers(string $name): array
    {
        return array_map(
            static fn (mixed $value): float => is_int($value) || is_float($value)
                ? (float) $value
                : throw new RuntimeException("$name is no number"),
            array_values($this->in($name)->values),
        );
    }

    /** @return list<string> */
    public function texts(string $name): array
    {
        return array_map(
            static fn (mixed $value): string => is_string($value)
                ? $value
                : throw new RuntimeException("$name is no text"),
            array_values($this->in($name)->values),
        );
    }
}
