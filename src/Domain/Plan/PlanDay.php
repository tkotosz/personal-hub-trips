<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use RuntimeException;

/**
 * What is planned for one day of a trip. Kept by its number and not by its date, so a trip that moves takes it along.
 *
 * @phpstan-import-type Route from PlanRoute
 * @phpstan-import-type Version from PlanVersion
 * @phpstan-import-type Night from PlanVersion
 * @phpstan-import-type Drive from PlanDrive
 * @phpstan-type OtherWay array{name: string, when: ?string, minutes: ?int, route: Route}
 * @phpstan-type Leg array{minutes: int, rideMeters: ?int, to: ?string, ferry: ?string, everyMinutes: ?int,
 *     departures: list<int>}
 * @phpstan-type Backup array{title: string, text: ?string, note: ?string, tooLate: ?string, legs: list<Leg>,
 *     steps: list<array{what: string, note: ?string, length: ?string}>}
 * @phpstan-type Sight array{name: string, where: ?string, text: ?string, url: ?string, latitude: ?float,
 *     longitude: ?float, alongMeters: ?int, offMeters: ?int, credit: ?string, picture: ?string}
 * @phpstan-type Fields array{kind: string, title: ?string, brief: ?string, lead: ?string, label: ?string,
 *     timeZone: ?string, route: ?Route, versions: list<Version>, chosen: int, timesNote: ?string, night: ?Night,
 *     notes: list<array{what: string, note: ?string}>, warnings: list<array{what: string, note: ?string}>,
 *     drives: list<Drive>, links: list<array{name: string, url: string, note: ?string}>, open: list<string>,
 *     otherWays: list<OtherWay>, backup: ?Backup, sights: list<Sight>}
 */
final readonly class PlanDay
{
    private const array KINDS = ['RIDE', 'HIKE', 'TRAVEL', 'REST', 'WORK'];
    private const int MOST_OTHER_WAYS = 20;
    private const int MOST_SIGHTS = 50;

    /**
     * @param int $version counted up with each change; 0 while nothing was planned
     * @param Fields $fields as the schema's type PlanDay has them, but for files and pictures: these are ids and names
     * @param array<string, string> $newPictures given with it, by name: WebP in Base64
     */
    private function __construct(
        public int $number,
        public int $version,
        public array $fields,
        public array $newPictures = [],
    ) {
    }

    public static function none(int $number): self
    {
        return self::fromStore($number, 0, ['kind' => 'REST']);
    }

    /**
     * For values from a trusted store: a mistake there is a bug.
     *
     * @param array<array-key, mixed> $fields
     */
    public static function fromStore(int $number, int $version, array $fields): self
    {
        $day = Given::stored($fields, static fn (Given $given): self => new self(
            $number,
            $version,
            self::fields($given, $number, null, null, static fn (Given $sight): ?string => $sight->string('picture')),
        ));

        return $day instanceof self ? $day : throw new RuntimeException("Stored day $number of a plan is not one");
    }

    /** The whole day as it is from now on. */
    public static function read(Given $given, self $before, GivenFiles $files): self
    {
        $pictures = [];
        $keep = static function (Given $sight) use ($before, &$pictures): ?string {
            $picture = PlanPicture::read($sight, $before->fields['sights']);
            if ($picture instanceof PlanPicture) {
                $pictures[$picture->name] = $picture->webp;
            }

            return $picture instanceof PlanPicture ? $picture->name : $picture;
        };
        $fields = self::fields($given, $before->number, $before->fields, $files, $keep);

        return new self($before->number, $before->version + 1, $fields, $pictures);
    }

    /** @return ?self null when it has no such version */
    public function choosing(int $version): ?self
    {
        return isset($this->fields['versions'][$version]) ? $this->with(['chosen' => $version]) : null;
    }

    /**
     * With the way of a file. A day nothing was planned for is a ride then.
     *
     * @param array<string, string> $renamed places that have another name in it: the old one, and the new one
     */
    public function drawn(WayOfDay $way, GpxFile $file, array $renamed = []): self|PlanMistakes
    {
        if (!$way->isIn($this)) {
            return $way->notFound();
        }
        [$versions, $otherWays] = [$this->fields['versions'], $this->fields['otherWays']];
        $changed = match (true) {
            $way->version !== null => ['versions' => array_values(array_replace($versions, [
                $way->version => [
                    ...$versions[$way->version],
                    'route' => PlanRoute::drawn($versions[$way->version]['route'], $file),
                ],
            ]))],
            $way->otherWay !== null => ['otherWays' => array_values(array_replace($otherWays, [
                $way->otherWay => [
                    ...$otherWays[$way->otherWay],
                    'route' => PlanRoute::drawn($otherWays[$way->otherWay]['route'], $file),
                ],
            ]))],
            default => [
                'kind' => $this->version === 0 ? 'RIDE' : $this->fields['kind'],
                'route' => PlanRoute::drawn($this->fields['route'], $file),
            ],
        };

        return $this->with($changed)->withSightsWhereTheyAre($renamed);
    }

    /** @return list<Route> all of its ways */
    public function ways(): array
    {
        return array_values(array_filter([
            $this->fields['route'],
            ...array_column($this->fields['versions'], 'route'),
            ...array_column($this->fields['otherWays'], 'route'),
        ], static fn (?array $route): bool => $route !== null));
    }

    /** What the year says of it, by its chosen version. */
    public function sums(): PlanSums
    {
        $chosen = $this->fields['versions'][$this->fields['chosen']] ?? null;
        $route = $chosen['route'] ?? $this->fields['route'];

        return new PlanSums(
            $this->fields['kind'] === 'RIDE',
            (int) round($route['distanceMeters'] ?? 0.0),
            $route['climbMeters'] ?? 0,
            PlanSums::outline($route['line'] ?? ''),
        );
    }

    /** @return list<string> the names of the pictures of its sights */
    public function pictures(): array
    {
        return array_values(array_filter(
            array_column($this->fields['sights'], 'picture'),
            static fn (?string $name): bool => $name !== null,
        ));
    }

    /**
     * As its files have them now.
     *
     * @param array<string, string> $renamed
     */
    private function withSightsWhereTheyAre(array $renamed): self|PlanMistakes
    {
        $places = self::placesOf($this->fields['route'], $this->fields['versions'], $this->fields['otherWays']);
        if ($places === null) {
            return $this;
        }
        $sights = [];
        $mistakes = new PlanMistakes();
        foreach ($this->fields['sights'] as $sight) {
            $sight['name'] = $renamed[PlacesOfDay::plain($sight['name'])] ?? $sight['name'];
            $place = $places->called($sight['name']);
            if ($place === null && $sight['latitude'] !== null) {
                $mistakes->add(new PlanMistake(['sights', $sight['name']], 'SIGHT_LOST', sprintf(
                    'The day has the sight "%s", but its GPX files have no place of that name.',
                    $sight['name'],
                )));
            }
            $sights[] = [...$sight, ...$place ?? []];
        }

        return $mistakes->all === []
            ? new self($this->number, $this->version, [...$this->fields, 'sights' => $sights], $this->newPictures)
            : $mistakes;
    }

    /**
     * @param ?Route $route
     * @param list<Version> $versions
     * @param list<OtherWay> $otherWays
     */
    private static function placesOf(?array $route, array $versions, array $otherWays): ?PlacesOfDay
    {
        return PlacesOfDay::of([$route, ...array_column($versions, 'route')], array_column($otherWays, 'route'));
    }

    /**
     * @param array{
     *     kind?: string, route?: Route, versions?: list<Version>, chosen?: int, otherWays?: list<OtherWay>
     * } $changed
     */
    private function with(array $changed): self
    {
        return new self($this->number, $this->version + 1, [...$this->fields, ...$changed]);
    }

    /**
     * @param ?Fields $kept what is there already
     * @param ?GivenFiles $files null: it comes from the store
     * @param callable(Given): ?string $picture gives the name of a sight's picture
     * @return Fields
     */
    private static function fields(
        Given $given,
        int $number,
        ?array $kept,
        ?GivenFiles $files,
        callable $picture,
    ): array {
        $versions = $given->each(
            'versions',
            static fn (Given $version): array => PlanVersion::read($version, $kept['versions'] ?? [], $files),
            PlanVersion::MOST,
        );
        $otherWays = $given->each(
            'otherWays',
            static fn (Given $way): array => self::otherWay($way, $kept['otherWays'] ?? [], $files),
            self::MOST_OTHER_WAYS,
        );
        $route = $given->one('route', static fn (Given $route): array
            => PlanRoute::read($route, $kept['route'] ?? null, $files));
        $places = $files === null ? null : self::placesOf($route, $versions, $otherWays);
        $sights = $given->each(
            'sights',
            static fn (Given $sight): array => self::sight($sight, $picture, $places, $kept['sights'] ?? []),
            self::MOST_SIGHTS,
        );
        // what is kept of them is found by their names
        $given->apart('versions', 'name', array_column($versions, 'name'));
        $given->apart('otherWays', 'name', array_column($otherWays, 'name'));
        $given->apart('sights', 'name', array_column($sights, 'name'));
        foreach ($versions as $i => $version) {
            if (in_array($number, array_column($version['goesWith'], 'day'), true)) {
                $given->mistaken(['versions', (string) $i, 'goesWith'], 'INVALID', 'These are versions of other days.');
            }
        }

        return [
            'kind' => $given->choice('kind', self::KINDS),
            'title' => $given->line('title'),
            'brief' => $given->line('brief'),
            'lead' => $given->text('lead'),
            'label' => $given->line('label'),
            'timeZone' => $given->timeZone('timeZone'),
            'route' => $route,
            'versions' => $versions,
            'chosen' => $given->number('chosen', 0, max(0, count($versions) - 1)) ?? 0,
            'timesNote' => $given->text('timesNote'),
            'night' => $given->one('night', PlanVersion::night(...)),
            'notes' => $given->each('notes', self::note(...)),
            'warnings' => $given->each('warnings', self::note(...)),
            'drives' => $given->each('drives', PlanDrive::read(...), PlanDrive::MOST),
            'links' => $given->each('links', static fn (Given $link): array => [
                'name' => $link->lineOf('name'),
                'url' => $link->url('url') ?? $link->missing('url', ''),
                'note' => $link->text('note'),
            ]),
            'open' => $given->texts('open'),
            'otherWays' => $otherWays,
            'backup' => $given->one('backup', self::backup(...)),
            'sights' => $sights,
        ];
    }

    /** @return array{what: string, note: ?string} */
    public static function note(Given $given): array
    {
        return ['what' => $given->textOf('what'), 'note' => $given->text('note')];
    }

    /**
     * @param list<OtherWay> $kept
     * @return OtherWay
     */
    private static function otherWay(Given $given, array $kept, ?GivenFiles $files): array
    {
        $name = $given->lineOf('name');
        $before = array_find($kept, static fn (array $way): bool => $way['name'] === $name);

        return [
            'name' => $name,
            'when' => $given->text('when'),
            'minutes' => $given->number('minutes', 0, PlanVersion::LAST_MINUTE),
            'route' => $given->one('route', static fn (Given $route): array
                => PlanRoute::read($route, $before['route'] ?? null, $files))
                ?? $given->missing('route', PlanRoute::none()),
        ];
    }

    /** @return Backup */
    private static function backup(Given $given): array
    {
        return [
            'title' => $given->lineOf('title'),
            'text' => $given->text('text'),
            'steps' => $given->each('steps', static fn (Given $step): array => [
                'what' => $step->textOf('what'),
                'note' => $step->text('note'),
                'length' => $step->line('length'),
            ]),
            'legs' => $given->each('legs', self::leg(...)),
            'note' => $given->text('note'),
            'tooLate' => $given->text('tooLate'),
        ];
    }

    /** @return Leg */
    private static function leg(Given $given): array
    {
        $leg = [
            'minutes' => $given->numberOf('minutes', 0, PlanVersion::LAST_MINUTE),
            'rideMeters' => $given->number('rideMeters', 0, PlanRoute::LONGEST_METERS),
            'to' => $given->line('to'),
            'ferry' => $given->line('ferry'),
            'everyMinutes' => $given->number('everyMinutes', 1, PlanVersion::LAST_MINUTE),
            'departures' => $given->numbers('departures', 0, PlanVersion::LAST_MINUTE),
        ];
        if (($leg['rideMeters'] === null) === ($leg['ferry'] === null)) {
            $given->wrong('ferry', 'INVALID', 'This is a ride with its rideMeters, or a ferry with its name.');
        }
        sort($leg['departures']);

        return $leg;
    }

    /**
     * @param callable(Given): ?string $picture
     * @param ?PlacesOfDay $places null: no way is drawn from a file, so the sight says where it is
     * @param list<Sight> $kept
     * @return Sight
     */
    private static function sight(Given $given, callable $picture, ?PlacesOfDay $places, array $kept): array
    {
        $hasNoPlace = $given->flag('hasNoPlace');
        $sight = [
            'name' => $given->lineOf('name'),
            'where' => $given->line('where'),
            'text' => $given->text('text'),
            'url' => $given->url('url'),
            'latitude' => $given->amount('latitude', -90, 90),
            'longitude' => $given->amount('longitude', -180, 180),
            'alongMeters' => $given->number('alongMeters', 0, PlanRoute::LONGEST_METERS),
            'offMeters' => $given->number('offMeters', 0, PlanRoute::FARTHEST_OFF_METERS),
            'credit' => $given->text('credit'),
            'picture' => $picture($given),
        ];
        if (($sight['latitude'] === null) !== ($sight['longitude'] === null)) {
            $given->wrong('latitude', 'INVALID', 'A place has a latitude and a longitude.');
        }

        $place = $places?->called($sight['name']);
        if ($places === null || $hasNoPlace) {
            return $hasNoPlace ? [...$sight, 'latitude' => null, 'longitude' => null] : $sight;
        }
        if ($place === null) {
            $before = array_find($kept, static fn (array $before): bool => $before['name'] === $sight['name']);
            if ($sight['latitude'] !== null || ($before['latitude'] ?? null) !== null) {
                $given->wrong('latitude', 'NOT_IN_FILE', 'The GPX files of the day have no place of this name, and a '
                    . 'sight is where they say: add it with changeTripPlanPlaces, or say that the sight hasNoPlace.');
            }

            return $sight;
        }
        if (
            $sight['latitude'] !== null && $sight['longitude'] !== null
            && !(PlanRoute::areTheSame($sight['latitude'], $place['latitude'])
                && PlanRoute::areTheSame($sight['longitude'], $place['longitude']))
        ) {
            $given->wrong('latitude', 'FROM_FILE', 'The place of this name is elsewhere in the GPX file of the day: '
                . 'leave latitude and longitude out. To move it, use changeTripPlanPlaces.');
        }

        return [...$sight, ...$place];
    }
}
