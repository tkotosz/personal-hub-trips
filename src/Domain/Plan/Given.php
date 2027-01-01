<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\TimeZone;
use App\Domain\Uuid;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * One object of a plan as it was given, by the app, by Claude or by the console: its fields are read one by one. What
 * is wrong is noted with the way to it and reading goes on, so that everything wrong is said at once. A field nobody
 * read is a mistake too. What is null is read as left out.
 */
final class Given
{
    private const int LONGEST_LINE = 200;
    private const int LONGEST_TEXT = 3000;
    private const int MOST = 200;

    /** @var array<array-key, true> the fields that were read */
    private array $read = [];

    /**
     * @param array<array-key, mixed> $values
     * @param list<string> $path
     * @param bool $isStored whether it was given earlier, perhaps to another release: then a field that is not known is
     *     passed over, and nothing is too long, too large or too many
     */
    private function __construct(
        private readonly array $values,
        private readonly array $path,
        private readonly PlanMistakes $mistakes,
        private readonly bool $isStored,
    ) {
    }

    /**
     * @template T of object
     * @param callable(self): ?T $read null: without what is wrong it makes no sense
     * @param list<string> $path where it stands in what was given
     * @return T|PlanMistakes
     */
    public static function from(mixed $values, callable $read, array $path = []): object
    {
        return self::made($values, $read, $path, false);
    }

    /**
     * What is kept in the store.
     *
     * @template T of object
     * @param array<array-key, mixed> $values
     * @param callable(self): T $read
     * @return T|PlanMistakes
     */
    public static function stored(array $values, callable $read): object
    {
        return self::made($values, $read, [], true);
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    /** @return list<string> */
    public function pathTo(string $name): array
    {
        return [...$this->path, $name];
    }

    /** Whether it was given at all, null too. */
    public function isSaid(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    /** Whether a mistake was found there. */
    public function isWrong(string $name): bool
    {
        return $this->mistakes->isAt($this->pathTo($name));
    }

    /** A text of one line. Null when it is empty. */
    public function line(string $name): ?string
    {
        $text = $this->string($name);

        return $text === null ? null : $this->upTo(self::LONGEST_LINE, $name, preg_replace('/\s+/u', ' ', $text));
    }

    public function lineOf(string $name): string
    {
        return $this->line($name) ?? $this->missing($name, '');
    }

    /** A text of any number of lines, in which [words](https://…) is a link and **words** is bold. */
    public function text(string $name): ?string
    {
        $text = $this->string($name);
        if ($text === null) {
            return null;
        }
        if (preg_match('~\]\((?!https?://|tel:)~i', $text) === 1) {
            $this->wrong($name, 'INVALID_LINK', 'A link goes to https://, http:// or tel:.');
        }
        if (preg_match('~</?[a-z][^>]*>~i', $text) === 1) {
            $this->wrong($name, 'NO_HTML', 'HTML is not read: [words](https://…) is a link, **words** is bold.');
        }

        return $this->upTo(self::LONGEST_TEXT, $name, $text);
    }

    public function textOf(string $name): string
    {
        return $this->text($name) ?? $this->missing($name, '');
    }

    /** Of any length. Null when it is empty. */
    public function string(string $name): ?string
    {
        $value = $this->value($name);
        if ($value !== null && !is_string($value)) {
            $this->wrong($name, 'INVALID', 'This is a text.');
        }

        // hard spaces too: a text that is left empty is none
        $text = is_string($value) ? mb_trim($value) : '';
        if (!$this->isStored && preg_match('/[\x00-\x08\x0E-\x1F\x7F]/', $text) === 1) {
            $this->wrong($name, 'INVALID', 'It has a character that is no text.');
        }

        return $text === '' ? null : $text;
    }

    /** To the last byte. */
    public function bytes(string $name): ?string
    {
        $value = $this->value($name);
        if ($value !== null && !is_string($value)) {
            $this->wrong($name, 'INVALID', 'This is a text.');
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function number(string $name, int $least, int $most): ?int
    {
        return $this->numberIn($this->value($name), [$name], $least, $most);
    }

    public function numberOf(string $name, int $least, int $most): int
    {
        return $this->number($name, $least, $most) ?? $this->missing($name, $least);
    }

    public function amount(string $name, float $least, float $most): ?float
    {
        $value = $this->value($name);
        if ($value === null) {
            return null;
        }
        if ((is_int($value) || is_float($value)) && ($this->isStored || ($value >= $least && $value <= $most))) {
            return (float) $value;
        }
        $this->wrong($name, 'INVALID', sprintf('This is a number from %s to %s.', $least, $most));

        return null;
    }

    public function amountOf(string $name, float $least, float $most): float
    {
        return $this->amount($name, $least, $most) ?? $this->missing($name, 0.0);
    }

    public function flag(string $name, bool $otherwise = false): bool
    {
        $value = $this->value($name) ?? $otherwise;
        if (!is_bool($value)) {
            $this->wrong($name, 'INVALID', 'This is true or false.');
        }

        return $value === true;
    }

    /** @param list<string> $among */
    public function choice(string $name, array $among, ?string $otherwise = null): string
    {
        $value = $this->value($name) ?? $otherwise ?? $this->missing($name, $among[0] ?? '');
        if (is_string($value) && in_array($value, $among, true)) {
            return $value;
        }
        $this->wrong($name, 'INVALID', 'This is one of ' . implode(', ', $among) . '.');

        return '';
    }

    /** @return ?string such as 2026-05-01 */
    public function day(string $name): ?string
    {
        return $this->checked($name, static fn (string $day): Day|InvalidValue => Day::from($day, $name));
    }

    public function dayOf(string $name): string
    {
        return $this->day($name) ?? $this->missing($name, '');
    }

    public function timeZone(string $name): ?string
    {
        return $this->checked($name, TimeZone::from(...));
    }

    /** The id of a trail. */
    public function uuid(string $name): ?string
    {
        return $this->checked($name, static fn (string $id): Uuid|InvalidValue => Uuid::from($id, $name));
    }

    /** The id of something else in the hub. */
    public function id(string $name): ?string
    {
        return $this->checked($name, static fn (string $id): HubId|InvalidValue => HubId::from($id, $name));
    }

    public function url(string $name): ?string
    {
        return $this->like($name, '~^https?://[^\s<>"]{1,990}$~iD', 'An address begins with https:// or http://.');
    }

    public function phone(string $name): ?string
    {
        return $this->like($name, '~^\+?[0-9][0-9 ()/-]{1,38}$~D', 'A phone number is written as +44 20 7946 0000.');
    }

    public function color(string $name): ?string
    {
        return $this->like($name, '~^#[0-9a-f]{6}$~iD', 'A color is written as #45c4e6.');
    }

    /** @return list<int> */
    public function numbers(string $name, int $least, int $most, int $atMost = self::MOST): array
    {
        $numbers = [];
        foreach ($this->items($name, $atMost) as $i => $item) {
            $numbers[] = $this->numberIn($item ?? '', [$name, (string) $i], $least, $most) ?? $least;
        }

        return $numbers;
    }

    /** @return list<string> */
    public function lines(string $name): array
    {
        return $this->strings($name, static fn (self $item): string => $item->lineOf('0'));
    }

    /** @return list<string> */
    public function texts(string $name): array
    {
        return $this->strings($name, static fn (self $item): string => $item->textOf('0'));
    }

    /** @return list<string> of something else in the hub */
    public function ids(string $name): array
    {
        return $this->strings($name, static fn (self $item): string => $item->id('0') ?? $item->missing('0', ''));
    }

    /**
     * @template T
     * @param callable(self): T $read
     * @return ?T
     */
    public function one(string $name, callable $read): mixed
    {
        $value = $this->value($name);

        return $value === null ? null : $this->inside($value, [$name], $read);
    }

    /**
     * @template T
     * @param callable(self): T $read
     * @return list<T>
     */
    public function each(string $name, callable $read, int $atMost = self::MOST, int $atLeast = 0): array
    {
        $all = [];
        foreach ($this->items($name, $atMost, $atLeast) as $i => $item) {
            $one = $this->inside($item, [$name, (string) $i], $read);
            if ($one !== null) {
                $all[] = $one;
            }
        }

        return $all;
    }

    /**
     * Of things in a list that are known by it, no two are the same.
     *
     * @param list<string|int> $known
     */
    public function apart(string $list, string $by, array $known): void
    {
        $right = array_filter($known, fn (int $i): bool
            => !$this->mistakes->isAt([...$this->path, $list, (string) $i, $by]), ARRAY_FILTER_USE_KEY);
        foreach (array_diff_key($right, array_unique($right)) as $i => $twice) {
            $this->mistaken([$list, (string) $i, $by], 'TWICE', "There is another \"$twice\" in the list.");
        }
    }

    public function wrong(string $name, string $code, string $message): void
    {
        $this->mistaken([$name], $code, $message);
    }

    /** @param list<string> $path from this object */
    public function mistaken(array $path, string $code, string $message): void
    {
        $this->mistakes->add(new PlanMistake([...$this->path, ...$path], $code, $message));
    }

    /**
     * @template T
     * @param T $otherwise what reading goes on with
     * @return T
     */
    public function missing(string $name, mixed $otherwise): mixed
    {
        // what is there and wrong is not missing
        if (!$this->isWrong($name)) {
            $this->wrong($name, 'MISSING', 'This is needed.');
        }

        return $otherwise;
    }

    /**
     * @template T of object
     * @param callable(self): ?T $read
     * @param list<string> $path
     * @return T|PlanMistakes
     */
    private static function made(mixed $values, callable $read, array $path, bool $isStored): object
    {
        $mistakes = new PlanMistakes();
        $made = self::object($values, $path, $mistakes, $isStored, $read);

        return $made === null || $mistakes->all !== [] ? $mistakes : $made;
    }

    /**
     * @template T
     * @param list<string> $path from this object
     * @param callable(self): T $read
     * @return ?T
     */
    private function inside(mixed $values, array $path, callable $read): mixed
    {
        return self::object($values, [...$this->path, ...$path], $this->mistakes, $this->isStored, $read);
    }

    /**
     * @template T
     * @param list<string> $path
     * @param callable(self): T $read
     * @return ?T
     */
    private static function object(
        mixed $values,
        array $path,
        PlanMistakes $mistakes,
        bool $isStored,
        callable $read,
    ): mixed {
        if (!is_array($values) || ($values !== [] && array_is_list($values))) {
            $mistakes->add(new PlanMistake($path, 'INVALID', 'This is an object with fields.'));

            return null;
        }
        $given = new self($values, $path, $mistakes, $isStored);
        $made = $read($given);
        foreach ($isStored ? [] : array_keys(array_diff_key($values, $given->read)) as $name) {
            $given->wrong((string) $name, 'UNKNOWN', 'There is no such field.');
        }

        return $made;
    }

    private function value(string $name): mixed
    {
        $this->read[$name] = true;

        return $this->values[$name] ?? null;
    }

    /** @return list<mixed> */
    private function items(string $name, int $atMost, int $atLeast = 0): array
    {
        $value = $this->value($name) ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            $this->wrong($name, 'INVALID', 'This is a list.');

            return [];
        }
        if (count($value) > $atMost && !$this->isStored) {
            $this->wrong($name, 'TOO_MANY', "There are at most $atMost.");

            return [];
        }
        if (count($value) < $atLeast && !$this->isStored) {
            $this->wrong($name, 'TOO_FEW', "There are at least $atLeast.");
        }

        return $value;
    }

    /**
     * @param callable(self): string $read reads the one field, 0, of an item
     * @return list<string>
     */
    private function strings(string $name, callable $read): array
    {
        $strings = [];
        foreach ($this->items($name, self::MOST) as $i => $item) {
            // a mistake of it is at the item's own place in the list
            $mistakes = new PlanMistakes();
            $strings[] = $read(new self([$item], [], $mistakes, $this->isStored));
            foreach ($mistakes->all as $mistake) {
                $this->mistaken([$name, (string) $i], $mistake->code, $mistake->message);
            }
        }

        return $strings;
    }

    /** @param list<string> $path */
    private function numberIn(mixed $value, array $path, int $least, int $most): ?int
    {
        if ($value === null) {
            return null;
        }
        $number = is_float($value) && floor($value) === $value ? (int) $value : $value;
        if (is_int($number) && ($this->isStored || ($number >= $least && $number <= $most))) {
            return $number;
        }
        $this->mistaken($path, 'INVALID', "This is a whole number from $least to $most.");

        return null;
    }

    /** @param callable(string): (Day|TimeZone|Uuid|HubId|InvalidValue) $from */
    private function checked(string $name, callable $from): ?string
    {
        $text = $this->string($name);
        $value = $text === null ? null : $from($text);
        if ($value instanceof InvalidValue) {
            $this->wrong($name, $value->code, $value->message);

            return null;
        }

        return $value?->asString();
    }

    private function like(string $name, string $pattern, string $message): ?string
    {
        $text = $this->string($name);
        if ($text === null || preg_match($pattern, $text) === 1) {
            return $text;
        }
        $this->wrong($name, 'INVALID', $message);

        return null;
    }

    private function upTo(int $longest, string $name, string $text): string
    {
        if (mb_strlen($text) > $longest && !$this->isStored) {
            $this->wrong($name, 'TOO_LONG', "It has at most $longest characters.");
        }

        return $text;
    }
}
