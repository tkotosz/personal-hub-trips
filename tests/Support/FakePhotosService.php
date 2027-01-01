<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Photo;
use App\Infrastructure\Hub\Subgraph;
use App\Infrastructure\Hub\WireTime;
use App\Infrastructure\Json;
use LogicException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;
use function Safe\preg_match_all;

/** The service photos with photos a test makes up: it answers what this service asks of it, and counts the questions. */
final class FakePhotosService
{
    private const int PAGE = 100;
    private const int BY_ID = 200;

    public int $questions = 0;

    /** @param list<Photo> $photos each with its thumbnail, the first one first */
    public function __construct(private readonly array $photos)
    {
    }

    public function subgraph(): Subgraph
    {
        return new Subgraph(new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->questions++;
            $body = $options['body'] ?? null;
            $asked = Json::object(json_decode(is_string($body) ? $body : '', true));

            return new MockResponse(json_encode(['data' => $this->answer($asked)]));
        }), 'http://photos.test', 'secret');
    }

    /** @return array<string, mixed> */
    private function answer(Json $asked): array
    {
        $query = $asked->text('query');

        return match (true) {
            str_contains($query, 'photosById(') => ['photosById' => $this->byId($query, $asked->in('variables'))],
            str_contains($query, 'totalCount') => $this->counts($query),
            str_contains($query, 'photos(') => ['photos' => $this->page($query, $asked->in('variables'))],
            default => throw new LogicException("It can't answer $query"),
        };
    }

    /** @return list<?array<string, mixed>> */
    private function byId(string $query, Json $variables): array
    {
        $ids = $variables->texts('ids');
        if (count($ids) > self::BY_ID) {
            throw new LogicException('Too many at once');
        }
        $known = [];
        foreach ($this->photos as $photo) {
            $known[$photo->id->asString()] = self::fields($query, $photo);
        }

        return array_map(static fn (string $id): ?array => $known[$id] ?? null, $ids);
    }

    /** @return array<string, array{totalCount: int}> */
    private function counts(string $query): array
    {
        preg_match_all('/(s\d+): .*?from: "([^"]+)", to: "([^"]+)"/', $query, $spans, PREG_SET_ORDER);
        $counts = [];
        foreach ($spans as [, $name, $from, $to]) {
            $counts[$name] = ['totalCount' => count($this->taken($from, $to))];
        }

        return $counts;
    }

    /** @return array<string, mixed> the latest first */
    private function page(string $query, Json $variables): array
    {
        $taken = array_reverse($this->taken($variables->text('from'), $variables->text('to')));
        $start = $variables->has('after') ? (int) $variables->text('after') : 0;
        $end = $start + self::PAGE;

        return [
            'nodes' => array_map(
                static fn (Photo $photo): array => self::fields($query, $photo),
                array_slice($taken, $start, self::PAGE),
            ),
            'pageInfo' => ['hasNextPage' => count($taken) > $end, 'endCursor' => (string) $end],
        ];
    }

    /** @return list<Photo> */
    private function taken(string $from, string $to): array
    {
        return array_values(array_filter($this->photos, static fn (Photo $photo): bool
            => WireTime::write($photo->takenAt) >= $from && WireTime::write($photo->takenAt) < $to));
    }

    /** @return array<string, mixed> only what the query selects */
    private static function fields(string $query, Photo $photo): array
    {
        $id = $photo->id->asString();

        return array_filter([
            'id' => $id,
            'takenAt' => WireTime::write($photo->takenAt),
            'kind' => $photo->isVideo ? 'VIDEO' : 'PHOTO',
            'position' => $photo->position === null ? null : [
                'latitude' => $photo->position->latitude,
                'longitude' => $photo->position->longitude,
            ],
            'width' => $photo->width,
            'height' => $photo->height,
            'large' => $photo->largeFile === null ? null : ['id' => $photo->largeFile],
            'clip' => $photo->clipFile === null ? null : ['id' => $photo->clipFile],
            'clipState' => $photo->isVideo && $photo->clipFile === null ? 'NONE' : 'READY',
            'thumbnail' => $photo->thumbnail,
            'thumbnailPath' => $photo->thumbnail === null ? null : "/thumbnails/$id.webp",
        ], static fn (string $field): bool => preg_match("/\b$field\b/", $query) === 1, ARRAY_FILTER_USE_KEY);
    }
}
