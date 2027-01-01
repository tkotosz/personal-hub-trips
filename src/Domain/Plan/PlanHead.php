<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\Period;
use RuntimeException;

/**
 * What is planned for a trip as a whole.
 *
 * @phpstan-type Todo array{id: string, what: string, note: ?string, due: ?string, dueText: ?string, isHard: bool,
 *     phone: ?string, isDone: bool}
 * @phpstan-type Weather array{place: string, heightMeters: ?int, dayAndNight: ?string, coldestNight: ?string,
 *     dryDays: ?string}
 * @phpstan-type File array{name: string, note: ?string, fileId: string}
 * @phpstan-type Fields array{summary: ?string, color: ?string, sleep: ?string, people: ?string, areDatesSettled: bool,
 *     daysOff: list<int>, areDaysOffApproved: bool, daysOffNote: ?string, workDays: list<int>, todos: list<Todo>,
 *     open: list<array{what: string, note: ?string}>,
 *     tickets: list<array{what: string, note: ?string, state: ?string}>, pack: list<string>, weather: list<Weather>,
 *     log: list<array{day: string, text: string}>, ideaIds: list<string>, trailId: ?string,
 *     stages: list<int>, otherDates: list<array{from: string, to: string, note: ?string}>, leftBehind: list<string>,
 *     files: list<File>, isOnSite: bool}
 */
final readonly class PlanHead
{
    private const int MOST_OTHER_DATES = 20;

    /** @param Fields $fields as the schema's ChangeTripPlanInput has them */
    private function __construct(public array $fields)
    {
    }

    public static function none(): self
    {
        return self::fromStore([]);
    }

    /**
     * For values from a trusted store: a mistake there is a bug.
     *
     * @param array<array-key, mixed> $fields
     */
    public static function fromStore(array $fields): self
    {
        $head = Given::stored($fields, static fn (Given $given): self
            => new self(self::fields($given, static fn (): string => '', Period::LONGEST, [], null)));

        return $head instanceof self ? $head : throw new RuntimeException('A stored plan is not one');
    }

    /**
     * With what is given; what is left out stays, and null is as if it was never said.
     *
     * @param callable(): string $newId for a to-do that has none
     * @param int $days how many the trip has
     */
    public function changed(Given $given, callable $newId, int $days, GivenFiles $files): self
    {
        $read = self::fields($given, $newId, $days, $this->fields['files'], $files);
        $fields = [...$this->fields, ...array_filter($read, $given->isSaid(...), ARRAY_FILTER_USE_KEY)];
        if (!$given->isSaid('stages') && $fields['trailId'] !== $this->fields['trailId']) {
            // those were of the other trail
            $fields['stages'] = [];
        }

        return new self($fields);
    }

    /** Its days off have to be asked for again. */
    public function unapproved(): self
    {
        return new self([...$this->fields, 'areDaysOffApproved' => false]);
    }

    /** @return ?self null when there is no such to-do */
    public function ticked(string $todo, bool $isDone): ?self
    {
        $todos = $this->fields['todos'];
        foreach ($todos as $i => $one) {
            if ($one['id'] === $todo) {
                $todos[$i]['isDone'] = $isDone;

                return new self([...$this->fields, 'todos' => $todos]);
            }
        }

        return null;
    }

    /**
     * @param callable(): string $newId
     * @param list<File> $kept the files that are there already
     * @param ?GivenFiles $files null: it comes from the store
     * @return Fields
     */
    private static function fields(
        Given $given,
        callable $newId,
        int $days,
        array $kept,
        ?GivenFiles $files,
    ): array {
        $todos = $given->each('todos', static fn (Given $todo): array => self::todo($todo, $newId));
        $given->apart('todos', 'id', array_column($todos, 'id'));
        $log = $given->each('log', static fn (Given $entry): array => [
            'day' => $entry->dayOf('day'),
            'text' => $entry->textOf('text'),
        ]);
        usort($log, static fn (array $a, array $b): int => $b['day'] <=> $a['day']);
        $ofPlan = $given->each('files', static fn (Given $file): array => self::file($file, $kept, $files));
        $given->apart('files', 'name', array_column($ofPlan, 'name'));

        return [
            'summary' => $given->line('summary'),
            'color' => $given->color('color'),
            'sleep' => $given->line('sleep'),
            'people' => $given->line('people'),
            'areDatesSettled' => $given->flag('areDatesSettled', true),
            'daysOff' => self::numbers($given, 'daysOff', 1, $days),
            'areDaysOffApproved' => $given->flag('areDaysOffApproved'),
            'daysOffNote' => $given->text('daysOffNote'),
            'workDays' => self::numbers($given, 'workDays', 1, $days),
            'todos' => $todos,
            'open' => $given->each('open', PlanDay::note(...)),
            'tickets' => $given->each('tickets', static fn (Given $ticket): array => [
                'what' => $ticket->lineOf('what'),
                'note' => $ticket->text('note'),
                'state' => $ticket->text('state'),
            ]),
            'pack' => $given->lines('pack'),
            'weather' => $given->each('weather', self::weather(...)),
            'log' => $log,
            'ideaIds' => array_values(array_unique($given->ids('ideaIds'))),
            'trailId' => $given->uuid('trailId'),
            'stages' => self::numbers($given, 'stages', 0, 10_000),
            'otherDates' => $given->each('otherDates', self::period(...), self::MOST_OTHER_DATES),
            'leftBehind' => $given->texts('leftBehind'),
            'files' => $ofPlan,
            'isOnSite' => $given->flag('isOnSite'),
        ];
    }

    /** @return list<int> each once, the first one first */
    private static function numbers(Given $given, string $name, int $least, int $most): array
    {
        $numbers = array_unique($given->numbers($name, $least, $most));
        sort($numbers);

        return $numbers;
    }

    /** @return array{from: string, to: string, note: ?string} */
    private static function period(Given $given): array
    {
        [$from, $to] = [$given->dayOf('from'), $given->dayOf('to')];
        $period = $from === '' || $to === '' ? null : Period::from(Day::fromTrusted($from), Day::fromTrusted($to));
        if ($period instanceof InvalidValue) {
            $given->wrong($period->field, $period->code, $period->message);
        }

        return ['from' => $from, 'to' => $to, 'note' => $given->text('note')];
    }

    /**
     * @param callable(): string $newId
     * @return Todo
     */
    private static function todo(Given $given, callable $newId): array
    {
        return [
            'id' => $given->id('id') ?? $newId(),
            'what' => $given->lineOf('what'),
            'note' => $given->text('note'),
            'due' => $given->day('due'),
            'dueText' => $given->line('dueText'),
            'isHard' => $given->flag('isHard'),
            'phone' => $given->phone('phone'),
            'isDone' => $given->flag('isDone'),
        ];
    }

    /**
     * Without a file, the one of this name stays.
     *
     * @param list<File> $kept
     * @return File
     */
    private static function file(Given $given, array $kept, ?GivenFiles $files): array
    {
        $name = $given->lineOf('name');
        $before = array_find($kept, static fn (array $file): bool => $file['name'] === $name);

        return [
            'name' => $name,
            'note' => $given->text('note'),
            'fileId' => ($files === null ? $given->id('fileId') : $files->idOf($given, $name))
                ?? $before['fileId'] ?? $given->missing('fileId', ''),
        ];
    }

    /** @return Weather */
    private static function weather(Given $given): array
    {
        return [
            'place' => $given->lineOf('place'),
            'heightMeters' => $given->number('heightMeters', -500, 9000),
            'dayAndNight' => $given->line('dayAndNight'),
            'coldestNight' => $given->line('coldestNight'),
            'dryDays' => $given->line('dryDays'),
        ];
    }
}
