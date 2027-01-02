<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/**
 * Places to add to the GPX file of a way, to change there and to take away.
 *
 * @phpstan-type Entry array{place: GpxPlace, was: ?int, along: ?int}
 * @phpstan-type Turnoff array{latitude: float, longitude: float, meters: ?float}
 */
final class PlaceChanges
{
    private const int MOST = 100;

    /** @var list<Entry> in the order of the file */
    private array $places;

    /** @var array<string, string> the old name of each that has another one now, as PlacesOfDay knows it, and the new */
    public private(set) array $renamed = [];

    /** @param list<GpxPlace> $places in the order of the file */
    private function __construct(array $places, private readonly DrawnWay $way)
    {
        $this->places = array_map(fn (GpxPlace $place, int $i): array => [
            'place' => $place,
            'was' => $i,
            'along' => $this->way->places?->alongMeters[$i] ?? null,
        ], $places, array_keys($places));
    }

    /**
     * @param list<GpxPlace> $places in the order of the file
     * @param DrawnWay $way of the same file
     */
    public static function read(Given $given, array $places, DrawnWay $way): self
    {
        $changes = new self($places, $way);
        $given->each('remove', $changes->remove(...), self::MOST);
        $given->each('change', $changes->change(...), self::MOST);
        $given->each('add', $changes->add(...), self::MOST);

        return $changes;
    }

    /** @return list<array{place: GpxPlace, was: ?int}> */
    public function all(): array
    {
        return array_map(
            static fn (array $entry): array => ['place' => $entry['place'], 'was' => $entry['was']],
            $this->places,
        );
    }

    private function remove(Given $given): bool
    {
        $at = $this->find($given);
        if ($at !== null) {
            array_splice($this->places, $at, 1);
        }

        return $at !== null;
    }

    private function change(Given $given): bool
    {
        $at = $this->find($given);
        // all of it is read, so that everything that is wrong is said at once
        $old = $at === null ? new GpxPlace(PlaceKind::Sight, '', 0.0, 0.0) : $this->places[$at]['place'];
        $place = self::place($given, $old, $given->line('newName') ?? $old->name);
        if ($at === null) {
            return false;
        }
        if ($place->name !== $old->name) {
            $this->renamed[PlacesOfDay::plain($old->name)] = $place->name;
        }
        $entry = [...$this->places[$at], 'place' => $place];
        if ($place->leftFor() === $old->leftFor() && $place->isElsewhere === $old->isElsewhere) {
            $this->places = array_values(array_replace($this->places, [$at => $entry]));
        } else {
            array_splice($this->places, $at, 1);
            $this->insert($entry, null);
        }

        return true;
    }

    private function add(Given $given): bool
    {
        $near = $given->number('alongMeters', 0, PlanRoute::LONGEST_METERS);
        $place = self::place($given, null, $given->lineOf('name'));
        $this->insert(['place' => $place, 'was' => null, 'along' => null], $near);

        return true;
    }

    /**
     * In the order in which the places are passed: that says which pass is meant where the way comes along twice.
     *
     * @param Entry $entry
     * @param ?int $near about where along the way it is passed; null: the first time
     */
    private function insert(array $entry, ?int $near): void
    {
        $passes = $entry['place']->isElsewhere ? [] : $this->way->way->passes($entry['place']->leftFor());
        usort($passes, static fn (array $a, array $b): int
            => abs($a['along'] - ($near ?? 0)) <=> abs($b['along'] - ($near ?? 0)));
        $along = isset($passes[0]) ? (int) round($passes[0]['along']) : null;
        $next = $along === null ? null : array_find_key(
            $this->places,
            static fn (array $other): bool => $other['along'] !== null && $other['along'] > $along,
        );
        array_splice($this->places, $next ?? count($this->places), 0, [[...$entry, 'along' => $along]]);
    }

    /** @return ?int which one is meant; null when there is none, which is noted */
    private function find(Given $given): ?int
    {
        $name = $given->lineOf('name');
        $near = $given->number('alongMeters', 0, PlanRoute::LONGEST_METERS);
        $called = array_filter($this->places, static fn (array $entry): bool
            => PlacesOfDay::plain($entry['place']->name) === PlacesOfDay::plain($name));
        if ($called === []) {
            if ($name !== '') {
                $given->wrong('name', 'NOT_FOUND', "The GPX file has no place called \"$name\".");
            }

            return null;
        }
        if (count($called) > 1 && $near === null) {
            $given->wrong('alongMeters', 'MISSING', sprintf(
                'The file has %d places called "%s": say with alongMeters which one is meant. They are at %s.',
                count($called),
                $name,
                implode(', ', array_map(static fn (array $entry): string
                    => $entry['along'] === null ? 'no place on the way' : (string) $entry['along'], $called)),
            ));

            return null;
        }
        uasort($called, static fn (array $a, array $b): int
            => abs(($a['along'] ?? PHP_INT_MAX) - ($near ?? 0)) <=> abs(($b['along'] ?? PHP_INT_MAX) - ($near ?? 0)));

        return array_key_first($called);
    }

    /** What is left out stays as it was, and an empty text takes it away. */
    private static function place(Given $given, ?GpxPlace $old, string $name): GpxPlace
    {
        $kind = $given->has('kind') || $old === null
            ? PlaceKind::tryFrom(strtolower($given->choice('kind', PlanRoute::kinds())))
            : null;
        $text = static fn (string $field, ?string $text, string $was): string => $given->has($field)
            ? $text ?? ''
            : $was;

        return new GpxPlace(
            $kind ?? $old->kind ?? PlaceKind::Sight,
            $name,
            $given->amount('latitude', -90, 90) ?? $old->latitude ?? $given->missing('latitude', 0.0),
            $given->amount('longitude', -180, 180) ?? $old->longitude ?? $given->missing('longitude', 0.0),
            $text('note', $given->text('note'), $old->note ?? ''),
            $text('opening', $given->text('opening'), $old->opening ?? ''),
            $text('url', $given->url('url'), $old->url ?? ''),
            $given->one('turnoff', self::turnoff(...)) ?? $old?->turnoff,
            $given->flag('isElsewhere', $old->isElsewhere ?? false),
        );
    }

    /** @return Turnoff */
    private static function turnoff(Given $given): array
    {
        return [
            'latitude' => $given->amountOf('latitude', -90, 90),
            'longitude' => $given->amountOf('longitude', -180, 180),
            'meters' => $given->amount('meters', 0, PlanRoute::FARTHEST_OFF_METERS),
        ];
    }
}
