<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddLap\AddLap;
use App\Application\AddLap\Data\LapToAdd;
use App\Application\ChangeLap\ChangeLap;
use App\Application\ChangeLap\Data\LapChange;
use App\Application\ChooseLapPhotos\ChooseLapPhotos;
use App\Application\ChooseLapPhotos\Data\LapPhotos;
use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\RemoveLake;
use App\Application\SaveLake\Data\LakeToSave;
use App\Application\SaveLake\SaveLake;
use App\Application\SaveLakeList\Data\LakeListToSave;
use App\Application\SaveLakeList\SaveLakeList;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ShowLakes;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Application\SuggestSlug\SuggestSlug;
use App\Domain\InvalidValue;
use App\Domain\Lake;
use App\Domain\NoSuchLake;
use GraphQL\Type\Definition\ResolveInfo;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of `schema/admin.graphql` about lakes and the laps around them. */
final readonly class LakeResolvers
{
    public function __construct(private Pipelines $pipelines, private SiteFields $site)
    {
    }

    /** @return array<string, callable(mixed, array<array-key, mixed>, mixed, ResolveInfo): mixed> */
    public function all(): array
    {
        return [
            'Query.lakes' => fn (mixed $root, array $args, mixed $context, ResolveInfo $asked): array
                => $this->lakes($asked),
            'Query.lake' => fn (mixed $root, array $args, mixed $context, ResolveInfo $asked): ?array
                => $this->lake(self::text($args, 'id'), $asked),
            'Mutation.saveLake' => fn (mixed $root, array $args): array => $this->save(self::input($args)),
            'Mutation.removeLake' => fn (mixed $root, array $args): array => $this->remove(self::text($args, 'id')),
            'Mutation.addLap' => fn (mixed $root, array $args): array => $this->addLap(self::input($args)),
            'Mutation.changeLap' => fn (mixed $root, array $args): array => $this->changeLap(self::input($args)),
            'Mutation.chooseLapPhotos' => fn (mixed $root, array $args): array
                => $this->choosePhotos(self::input($args)),
            'Mutation.saveLakeList' => fn (mixed $root, array $args): array => $this->saveList(self::input($args)),
        ];
    }

    /** @return array<string, mixed> */
    private function lakes(ResolveInfo $asked): array
    {
        $lakes = $asked->getFieldSelection(2)['lakes'] ?? [];
        $shown = $this->pipelines->run(ShowLakes::class, self::query(null, is_array($lakes) ? $lakes : []));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchLake => throw new RuntimeException('The list of the lakes has no lake to miss'),
            default => [
                'title' => $shown->list->title->asString(),
                'text' => $shown->list->text->orNull(),
                'isOnSite' => $shown->list->isOn,
                'siteUrl' => $this->site->lakes(),
                'lakes' => array_map($this->shown(...), $shown->lakes),
            ],
        };
    }

    /** @return ?array<string, mixed> */
    private function lake(string $id, ResolveInfo $asked): ?array
    {
        $shown = $this->pipelines->run(ShowLakes::class, self::query($id, $asked->getFieldSelection(1)));

        return match (true) {
            $shown instanceof BrokenPipe => throw self::failure($shown),
            $shown instanceof NoSuchLake => null,
            default => array_map($this->shown(...), $shown->lakes)[0] ?? null,
        };
    }

    /**
     * Photos are asked for, and counted, only when somebody wants them.
     *
     * @param array<array-key, mixed> $fields those that are wanted of a lake
     */
    private static function query(?string $id, array $fields): LakesQuery
    {
        $ofLaps = [];
        foreach (['laps', 'leftOut'] as $laps) {
            $ofLaps += is_array($fields[$laps] ?? null) ? $fields[$laps] : [];
        }

        return new LakesQuery($id, isset($ofLaps['photos']), isset($ofLaps['photoCount']));
    }

    /** @return array<string, mixed> */
    private function shown(ShownLake $shown): array
    {
        return [
            ...LakeFields::lake($shown),
            'site' => $shown->site === null ? null : $this->site->page($shown->site),
            // called by GraphQL only when it is asked for
            'siteSlug' => function () use ($shown): string {
                $slug = $this->pipelines->run(SuggestSlug::class, new SlugQuery($shown));

                return $slug instanceof BrokenPipe ? throw self::failure($slug) : $slug->asString();
            },
        ];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function save(array $input): array
    {
        $meters = $input['loopMeters'] ?? null;

        return $this->changed($this->pipelines->run(SaveLake::class, new LakeToSave(
            self::textOrNull($input, 'id'),
            self::textOrNull($input, 'name'),
            is_float($meters) || is_int($meters) ? (float) $meters : null,
            self::textOrNull($input, 'timeZone'),
            self::textOrNull($input, 'text'),
            self::textOrNull($input, 'fileId'),
            self::textOrNull($input, 'spotId'),
            self::yesOrNo($input, 'hasPage'),
        )), 'id');
    }

    /** @return array<string, mixed> */
    private function remove(string $id): array
    {
        $removed = $this->pipelines->run(RemoveLake::class, new LakeToRemove($id));

        return match (true) {
            $removed instanceof BrokenPipe => throw self::failure($removed),
            $removed instanceof NoSuchLake => ['removedId' => null, 'userErrors' => [self::noSuchLake(['id'])]],
            default => ['removedId' => $removed->id->asString(), 'userErrors' => []],
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function addLap(array $input): array
    {
        return $this->changed($this->pipelines->run(AddLap::class, new LapToAdd(
            self::text($input, 'lakeId'),
            self::texts($input, 'activityIds'),
        )), 'lakeId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function changeLap(array $input): array
    {
        return $this->changed($this->pipelines->run(ChangeLap::class, new LapChange(
            self::text($input, 'lakeId'),
            self::text($input, 'lapId'),
            self::yesOrNo($input, 'isLap'),
            self::textOrNull($input, 'title'),
            self::textOrNull($input, 'notFastestBecause'),
        )), 'lakeId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function choosePhotos(array $input): array
    {
        return $this->changed($this->pipelines->run(ChooseLapPhotos::class, new LapPhotos(
            self::text($input, 'lakeId'),
            self::text($input, 'lapId'),
            self::texts($input, 'photoIds'),
        )), 'lakeId');
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function saveList(array $input): array
    {
        $saved = $this->pipelines->run(SaveLakeList::class, new LakeListToSave(
            self::text($input, 'title'),
            self::textOrNull($input, 'text'),
            self::yesOrNo($input, 'isOnSite') === true,
        ));

        return match (true) {
            $saved instanceof BrokenPipe => throw self::failure($saved),
            $saved instanceof InvalidValue => ['lakes' => null, 'userErrors' => [self::invalid($saved)]],
            // called by GraphQL only when it is asked for
            default => [
                'lakes' => fn (mixed $root, array $args, mixed $context, ResolveInfo $asked): array
                    => $this->lakes($asked),
                'userErrors' => [],
            ],
        };
    }

    /**
     * The lake after a change, or why there was none.
     *
     * @param string $id where the lake's id stands in the input
     * @return array<string, mixed>
     */
    private function changed(Lake|InvalidValue|NoSuchLake|BrokenPipe $result, string $id): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof NoSuchLake => ['lake' => null, 'userErrors' => [self::noSuchLake(['input', $id])]],
            $result instanceof InvalidValue => ['lake' => null, 'userErrors' => [self::invalid($result)]],
            // called by GraphQL only when it is asked for
            default => [
                'lake' => fn (mixed $root, array $args, mixed $context, ResolveInfo $asked): ?array
                    => $this->lake($result->id->asString(), $asked),
                'userErrors' => [],
            ],
        };
    }

    /** @return array<string, mixed> */
    private static function invalid(InvalidValue $why): array
    {
        return ['path' => ['input', $why->field], 'code' => $why->code, 'message' => $why->message];
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function noSuchLake(array $path): array
    {
        return ['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'There is no such lake.'];
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The lakes could not be read or changed', 0, $why->exception);
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    private static function input(array $args): array
    {
        return is_array($args['input'] ?? null) ? $args['input'] : [];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return list<string>
     */
    private static function texts(array $args, string $name): array
    {
        return array_values(array_filter(is_array($args[$name] ?? null) ? $args[$name] : [], is_string(...)));
    }

    /** @param array<array-key, mixed> $args */
    private static function text(array $args, string $name): string
    {
        return self::textOrNull($args, $name) ?? '';
    }

    /** @param array<array-key, mixed> $args */
    private static function textOrNull(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<array-key, mixed> $args */
    private static function yesOrNo(array $args, string $name): ?bool
    {
        return is_bool($args[$name] ?? null) ? $args[$name] : null;
    }
}
