<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Everything that is wrong in a plan as it was given: nothing of it is kept. */
final class PlanMistakes implements DomainError
{
    /** @var list<PlanMistake> */
    public private(set) array $all = [];

    #[NoThrow]
    public function __construct(PlanMistake ...$all)
    {
        $this->all = array_values($all);
    }

    /** @param list<string> $path */
    public static function one(array $path, string $code, string $message): self
    {
        return new self(new PlanMistake($path, $code, $message));
    }

    /** Of a day. */
    public static function noSuchVersion(): self
    {
        return self::one(['version'], 'NOT_FOUND', 'The day has no such version: they are counted from 0.');
    }

    /** @param int $version the one it is now */
    public static function changedMeanwhile(int $version): self
    {
        return self::one(
            ['version'],
            'CHANGED',
            "The day was changed since it was read: it is version $version now.",
        );
    }

    /** What was read twice is said once. */
    public function add(PlanMistake $mistake): void
    {
        $isSaid = array_any($this->all, static fn (PlanMistake $said): bool
            => $said->path === $mistake->path && $said->code === $mistake->code);
        if (!$isSaid) {
            $this->all[] = $mistake;
        }
    }

    /** @param list<string> $path */
    public function isAt(array $path): bool
    {
        return array_any($this->all, static fn (PlanMistake $mistake): bool => $mistake->path === $path);
    }
}
