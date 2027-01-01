<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

/** A row of the database, its columns read as what they are. */
final readonly class Row
{
    /** @param array<array-key, mixed> $columns */
    public function __construct(private array $columns)
    {
    }

    public function text(string $column): string
    {
        return $this->textOrNull($column) ?? throw new RuntimeException("The column $column has no text");
    }

    public function textOrNull(string $column): ?string
    {
        $value = $this->columns[$column] ?? null;

        return is_string($value) ? $value : null;
    }

    public function number(string $column): int
    {
        return $this->numberOrNull($column) ?? throw new RuntimeException("The column $column has no number");
    }

    public function numberOrNull(string $column): ?int
    {
        $value = $this->columns[$column] ?? null;

        return is_int($value) || is_numeric($value) ? (int) $value : null;
    }

    /** @return list<string> from a JSON array */
    public function texts(string $column): array
    {
        return array_values(array_filter($this->list($column), is_string(...)));
    }

    /** @return list<mixed> from a JSON array */
    public function list(string $column): array
    {
        return array_values($this->byName($column));
    }

    /** @return array<array-key, mixed> from a JSON object */
    public function byName(string $column): array
    {
        try {
            $values = json_decode($this->text($column), true);
        } catch (JsonException $exception) {
            throw new RuntimeException("The column $column has no list", 0, $exception);
        }

        return is_array($values) ? $values : [];
    }
}
