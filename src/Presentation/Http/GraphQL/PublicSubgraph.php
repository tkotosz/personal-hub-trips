<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\FindPublicAddress\Data\PublicAddressQuery;
use App\Application\FindPublicAddress\FindPublicAddress;
use App\Application\OpenPublicPage\Data\PublicPageQuery;
use App\Application\OpenPublicPage\OpenPublicPage;
use App\Application\ShowPublicAdventures\Data\PublicAdventuresQuery;
use App\Application\ShowPublicAdventures\ShowPublicAdventures;
use App\Application\ShowPublicLakePages\Data\PublicLakePagesQuery;
use App\Application\ShowPublicLakePages\ShowPublicLakePages;
use App\Application\ShowPublicLakes\Data\PublicLakesQuery;
use App\Application\ShowPublicLakes\ShowPublicLakes;
use App\Application\ShowPublicPlans\Data\PublicPlansQuery;
use App\Application\ShowPublicPlans\ShowPublicPlans;
use App\Domain\AdventureKind;
use App\Domain\NoSuchPage;
use App\Domain\Plan\PublicPlan;
use App\Domain\PublicLakeList;
use App\Domain\PublicPage;
use App\Domain\Site;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;
use function Safe\json_decode;

/**
 * The public GraphQL subgraph (`schema/public.graphql`). Its answers are the copies as they were made
 * (`SiteTripCopy`, `SiteTrailCopy`, `SiteLakeCopy`, `SiteLakesCopy`), with their address and those of their pictures.
 */
final class PublicSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly Site $site)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/public.graphql'),
            resolvers: [
                'Query.publicAdventures' => fn (): array => $this->adventures(),
                'Query.publicAddress' => fn (mixed $root, array $args): ?array => $this->address(self::slug($args)),
                'Query.publicTrip' => fn (mixed $root, array $args): ?array
                    => $this->page(self::slug($args), AdventureKind::Trip),
                'Query.publicTrail' => fn (mixed $root, array $args): ?array
                    => $this->page(self::slug($args), AdventureKind::Trail),
                'Query.publicLakes' => fn (): ?array => $this->lakes(),
                'Query.publicLakePages' => fn (): array => $this->lakePages(),
                'Query.publicLakePage' => fn (mixed $root, array $args): ?array
                    => $this->page(self::slug($args), AdventureKind::Lake),
                'Query.publicPlans' => fn (): array => $this->plans(),
                'PublicPicture.small' => fn (mixed $picture): string => $this->site->smallPicture(self::name($picture)),
                'PublicPicture.large' => fn (mixed $picture): ?string
                    => is_array($picture) && ($picture['hasLarge'] ?? null) === true
                        ? $this->site->largePicture(self::name($picture))
                        : null,
                // a copy an older release made does not say it
                'PublicPhoto.hasClip' => static fn (mixed $photo): bool
                    => is_array($photo) && ($photo['hasClip'] ?? null) === true,
            ],
        );
    }

    /** @return list<array<mixed>> */
    private function adventures(): array
    {
        $listed = $this->pipelines->run(ShowPublicAdventures::class, new PublicAdventuresQuery());

        return $listed instanceof BrokenPipe
            ? throw self::failure($listed)
            : array_map(self::read(...), $listed->cards);
    }

    /** @return ?array<mixed> */
    private function address(string $slug): ?array
    {
        $card = $this->pipelines->run(FindPublicAddress::class, new PublicAddressQuery($slug));

        return match (true) {
            $card instanceof BrokenPipe => throw self::failure($card),
            $card instanceof NoSuchPage => null,
            default => self::read($card),
        };
    }

    /** @return ?array<mixed> */
    private function page(string $slug, AdventureKind $kind): ?array
    {
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery($slug, $kind));

        return match (true) {
            $page instanceof BrokenPipe => throw self::failure($page),
            $page instanceof NoSuchPage => null,
            default => $this->withPreview($page),
        };
    }

    /** @return ?array<mixed> */
    private function lakes(): ?array
    {
        $list = $this->pipelines->run(ShowPublicLakes::class, new PublicLakesQuery());

        return match (true) {
            $list instanceof BrokenPipe => throw self::failure($list),
            $list instanceof NoSuchPage => null,
            default => self::withPages($list),
        };
    }

    /** @return list<array<mixed>> */
    private function lakePages(): array
    {
        $shown = $this->pipelines->run(ShowPublicLakePages::class, new PublicLakePagesQuery());

        return $shown instanceof BrokenPipe
            ? throw self::failure($shown)
            : array_map($this->withPreview(...), $shown->pages);
    }

    /** @return array<mixed> */
    private function withPreview(PublicPage $page): array
    {
        return [
            ...self::read($page),
            'preview' => $page->preview === null ? null : $this->site->preview($page->preview),
        ];
    }

    /** @return array<mixed> each lake with where its page is, in place of its id */
    private static function withPages(PublicLakeList $list): array
    {
        $fields = json_decode($list->json, true);
        $fields = is_array($fields) ? $fields : [];
        $lakes = [];
        foreach (is_array($fields['lakes'] ?? null) ? $fields['lakes'] : [] as $lake) {
            $lake = is_array($lake) ? $lake : [];
            $page = is_string($lake['id'] ?? null) ? $list->pages[$lake['id']] ?? null : null;
            unset($lake['id']);
            $lakes[] = [...$lake, 'pageSlug' => $page?->asString()];
        }

        return [...$fields, 'lakes' => $lakes];
    }

    /** @return list<array<string, mixed>> */
    private function plans(): array
    {
        $shown = $this->pipelines->run(ShowPublicPlans::class, new PublicPlansQuery());

        // each field is named here on purpose
        return $shown instanceof BrokenPipe
            ? throw self::failure($shown)
            : array_map(static fn (PublicPlan $plan): array => [
                'name' => $plan->name,
                'summary' => $plan->summary,
                'month' => $plan->month,
                'distanceMeters' => $plan->distanceMeters,
            ], $shown->plans);
    }

    /** @return array<mixed> */
    private static function read(PublicPage $page): array
    {
        $fields = json_decode($page->json, true);

        return ['slug' => $page->slug->asString(), ...(is_array($fields) ? $fields : [])];
    }

    private static function name(mixed $picture): string
    {
        return is_array($picture) && is_string($picture['name'] ?? null)
            ? $picture['name']
            : throw new RuntimeException('A picture has no name');
    }

    /** @param array<array-key, mixed> $args */
    private static function slug(array $args): string
    {
        return is_string($args['slug'] ?? null) ? $args['slug'] : '';
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The owner\'s site could not be read', 0, $why->exception);
    }
}
