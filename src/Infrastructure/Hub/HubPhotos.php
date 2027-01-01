<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Position;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use App\Infrastructure\Json;
use RuntimeException;

use function Safe\json_encode;

/** The photos from the platform's service `photos`, over its admin subgraph. */
final readonly class HubPhotos implements Photos
{
    /** What it makes at once. */
    private const int AT_ONCE = 50;
    /** How many pictures one question asks for, and how many such questions are asked at the same time. */
    private const int PICTURES = 10;
    private const int ASKED_AT_ONCE = 6;
    private const string FIELDS = 'id takenAt kind position { latitude longitude } width height';
    private const string PHOTOS = 'query ($from: DateTime, $to: DateTime, $after: String) {'
        . ' photos(first: 100, after: $after, filter: { from: $from, to: $to }) {'
        . ' nodes { ' . self::FIELDS . ' } pageInfo { hasNextPage endCursor } } }';
    private const string LARGE = 'mutation ($photoIds: [ID!]!) {'
        . ' makeLargePictures(input: { photoIds: $photoIds }) { photos { id kind } userErrors { code } } }';
    private const string CLIPS = 'mutation ($photoIds: [ID!]!) {'
        . ' makeClips(input: { photoIds: $photoIds }) { userErrors { code } } }';

    public function __construct(private Subgraph $photos)
    {
    }

    public function in(Span $span): array
    {
        try {
            $photos = [];
            $after = null;
            do {
                $page = $this->photos->ask(self::PHOTOS, [
                    'from' => WireTime::write($span->from),
                    'to' => WireTime::write($span->to),
                    'after' => $after,
                ])->in('photos');
                $photos = [...$photos, ...array_map(self::photo(...), $page->list('nodes'))];
                $more = $page->in('pageInfo');
                $after = $more->isTrue('hasNextPage') ? $more->text('endCursor') : null;
            } while ($after !== null);
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }

        // the service gives the latest first
        return array_reverse($photos);
    }

    public function count(array $spans): array
    {
        $counts = [];
        foreach ($spans as $number => $span) {
            $filter = sprintf(
                '{ from: %s, to: %s }',
                json_encode(WireTime::write($span->from)),
                json_encode(WireTime::write($span->to)),
            );
            $counts[] = "s$number: photos(first: 1, filter: $filter) { totalCount }";
        }
        if ($counts === []) {
            return [];
        }
        try {
            $answer = $this->photos->ask('{ ' . implode(' ', $counts) . ' }');

            return array_map(
                static fn (int $number): int => (int) $answer->in("s$number")->number('totalCount'),
                array_keys($spans),
            );
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    public function of(array $ids): array
    {
        $parts = array_chunk($ids, self::PICTURES);
        $answers = $this->photos->askEach(array_map(static fn (array $some): array => ['{ ' . implode(' ', array_map(
            static fn (int $number, HubId $id): string => "p$number: photo(id: "
                . json_encode($id->asString()) . ') { ' . self::FIELDS
                . ' large { id } clip { id } clipState thumbnail }',
            array_keys($some),
            $some,
        )) . ' }', []], $parts), self::ASKED_AT_ONCE);
        $photos = [];
        try {
            foreach ($answers as $part => $answer) {
                if ($answer instanceof RuntimeException) {
                    throw $answer;
                }
                foreach ($parts[$part] as $number => $id) {
                    // null: it no longer exists
                    if ($answer->has("p$number")) {
                        $photos[$id->asString()] = self::photo($answer->in("p$number"));
                    }
                }
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }

        return $photos;
    }

    public function wantLarge(array $ids): void
    {
        $videos = [];
        try {
            foreach ($this->want(self::LARGE, 'makeLargePictures', $ids) as $answer) {
                foreach ($answer->list('photos') as $photo) {
                    if ($photo->text('kind') === 'VIDEO') {
                        $videos[] = HubId::fromTrusted($photo->text('id'));
                    }
                }
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
        $this->wantClips($videos);
    }

    public function wantClips(array $ids): void
    {
        try {
            $this->want(self::CLIPS, 'makeClips', $ids);
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    /**
     * @param list<HubId> $ids
     * @return list<Json> what it answered to each part of them
     */
    private function want(string $mutation, string $name, array $ids): array
    {
        $answers = [];
        foreach (array_chunk($ids, self::AT_ONCE) as $some) {
            $answers[] = $answer = $this->photos->ask($mutation, [
                'photoIds' => array_map(static fn (HubId $id): string => $id->asString(), $some),
            ])->in($name);
            foreach ($answer->list('userErrors') as $error) {
                throw new RuntimeException("$name was refused: " . $error->text('code'));
            }
        }

        return $answers;
    }

    private static function photo(Json $photo): Photo
    {
        return new Photo(
            HubId::fromTrusted($photo->text('id')),
            WireTime::read($photo->text('takenAt')),
            $photo->text('kind') === 'VIDEO',
            $photo->has('position') ? Position::fromTrusted(
                $photo->in('position')->number('latitude'),
                $photo->in('position')->number('longitude'),
            ) : null,
            $photo->has('width') ? (int) $photo->number('width') : null,
            $photo->has('height') ? (int) $photo->number('height') : null,
            $photo->has('large') ? $photo->in('large')->text('id') : null,
            $photo->has('thumbnail') ? $photo->text('thumbnail') : null,
            $photo->has('clip') ? $photo->in('clip')->text('id') : null,
            $photo->has('clipState') && $photo->text('clipState') === 'NONE',
        );
    }

    private static function unavailable(RuntimeException $exception): SourceUnavailable
    {
        return new SourceUnavailable('The service photos did not answer as expected.', $exception);
    }
}
