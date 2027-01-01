<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/** Statements on the service's database: a failure says what could not be done. */
final readonly class Database
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<string, string|int|null> $values
     * @return list<Row>
     */
    public function rows(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return array_map(
                static fn (mixed $row): Row => new Row(is_array($row) ? $row : []),
                array_values($statement->fetchAll(PDO::FETCH_ASSOC)),
            );
        } catch (PDOException $exception) {
            throw new RuntimeException("The database could not be read: {$exception->getMessage()}", 0, $exception);
        }
    }

    /** @param array<string, string|int|null> $values */
    public function run(string $sql, array $values = []): void
    {
        try {
            $this->pdo->prepare($sql)->execute($values);
        } catch (PDOException $exception) {
            throw new RuntimeException("The database could not be changed: {$exception->getMessage()}", 0, $exception);
        }
    }

    /**
     * All that it does or, when it throws, nothing. Within another one it is a part of that.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function atOnce(callable $work): mixed
    {
        return $this->pdo->inTransaction() ? $work() : $this->transaction($work);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        try {
            $this->pdo->beginTransaction();
            $done = $work();
            $this->pdo->commit();

            return $done;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
