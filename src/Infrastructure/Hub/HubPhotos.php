<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\Asked;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Position;
use App\Domain\SourceUnavailable;
use App\Domain\Span;
use App\Infrastructure\Json;
use Closure;
use RuntimeException;

use function Safe\json_encode;

/** The photos from the platform's service `photos`, over its admin subgraph. */
final readonly class HubPhotos implements Photos
{
    /** What it makes at once. */
    private const int AT_ONCE = 50;
    /** How many thumbnails one question asks for, and how many such questions are asked at the same time. */
    private const int PICTURES = 10;
    private const int ASKED_AT_ONCE = 6;
    private const string FIELDS = 'id takenAt kind position { latitude longitude } width height';
    private const string PHOTOS = 'query ($from: DateTime, $to: DateTime, $after: String) {'
        . ' photos(first: 100, after: $after, filter: { from: $from, to: $to }) {'
        . ' nodes { ' . self::FIELDS . ' } pageInfo { hasNextPage endCursor } } }';
    /** How many photos the service gives at once by their ids. */
    private const int BY_ID_AT_ONCE = 200;
    private const string BY_ID = 'query ($ids: [ID!]!) { photosById(ids: $ids) { ' . self::FIELDS
        . ' large { id } clip { id } clipState thumbnailPath } }';
    private const string THUMBNAILS = 'query ($ids: [ID!]!) { photosById(ids: $ids) { thumbnail } }';
    private const string LARGE = 'mutation ($photoIds: [ID!]!) {'
        . ' makeLargePictures(input: { photoIds: $photoIds }) { photos { id kind } userErrors { code } } }';
    private const string CLIPS = 'mutation ($photoIds: [ID!]!) {'
        . ' makeClips(input: { photoIds: $photoIds }) { userErrors { code } } }';

    public function __construct(private Subgraph $photos)
    {
    }

    public function in(Span $span): Asked
    {
        $page = fn (?string $after): StartedQuestions => $this->begin([[self::PHOTOS, [
            'from' => WireTime::write($span->from),
            'to' => WireTime::write($span->to),
            'after' => $after,
        ]]]);
        $first = $page(null);

        return self::asked(static function () use ($page, $first): array {
            $photos = [];
            $asked = $first;
            while ($asked !== null) {
                $answer = $asked->answers()[0]->in('photos');
                $photos = [...$photos, ...array_map(self::photo(...), $answer->list('nodes'))];
                $more = $answer->in('pageInfo');
                $asked = $more->isTrue('hasNextPage') ? $page($more->text('endCursor')) : null;
            }

            // the service gives the latest first
            return array_reverse($photos);
        });
    }

    public function count(array $spans): Asked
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
        $asked = $this->begin($counts === [] ? [] : [['{ ' . implode(' ', $counts) . ' }', []]]);

        return self::asked(static function () use ($asked, $spans): array {
            $answer = $asked->answers()[0] ?? null;

            return $answer === null ? [] : array_map(
                static fn (int $number): int => (int) $answer->in("s$number")->number('totalCount'),
                array_keys($spans),
            );
        });
    }

    public function of(array $ids): Asked
    {
        $parts = array_chunk($ids, self::BY_ID_AT_ONCE);
        $asked = $this->begin(array_map(
            static fn (array $some): array => [self::BY_ID, ['ids' => self::texts($some)]],
            $parts,
        ));

        return self::asked(static function () use ($asked, $parts): array {
            $photos = [];
            foreach ($asked->answers() as $part => $answer) {
                foreach ($answer->listWithGaps('photosById') as $number => $photo) {
                    if ($photo !== null) {
                        $photos[$parts[$part][$number]->asString()] = self::photo($photo);
                    }
                }
            }

            return $photos;
        });
    }

    public function thumbnails(array $ids): array
    {
        $parts = array_chunk($ids, self::PICTURES);
        $answers = $this->photos->askEach(array_map(
            static fn (array $some): array => [self::THUMBNAILS, ['ids' => self::texts($some)]],
            $parts,
        ), self::ASKED_AT_ONCE);
        $thumbnails = [];
        try {
            foreach ($answers as $part => $answer) {
                if ($answer instanceof RuntimeException) {
                    throw $answer;
                }
                foreach ($answer->listWithGaps('photosById') as $number => $photo) {
                    if ($photo?->has('thumbnail') === true) {
                        $thumbnails[$parts[$part][$number]->asString()] = $photo->text('thumbnail');
                    }
                }
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }

        return $thumbnails;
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
                'photoIds' => self::texts($some),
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
            clipFile: $photo->has('clip') ? $photo->in('clip')->text('id') : null,
            needsClip: $photo->has('clipState') && $photo->text('clipState') === 'NONE',
            thumbnailPath: $photo->has('thumbnailPath') ? $photo->text('thumbnailPath') : null,
        );
    }

    /** @param list<array{string, array<string, string|list<string>|null>}> $questions */
    private function begin(array $questions): StartedQuestions
    {
        try {
            return $this->photos->begin($questions);
        } catch (RuntimeException $exception) {
            throw self::unavailable($exception);
        }
    }

    /**
     * @template T
     * @param Closure(): T $read
     * @return Asked<T>
     */
    private static function asked(Closure $read): Asked
    {
        return new Asked(static function () use ($read): mixed {
            try {
                return $read();
            } catch (RuntimeException $exception) {
                throw self::unavailable($exception);
            }
        });
    }

    /**
     * @param list<HubId> $ids
     * @return list<string>
     */
    private static function texts(array $ids): array
    {
        return array_map(static fn (HubId $id): string => $id->asString(), $ids);
    }

    private static function unavailable(RuntimeException $exception): SourceUnavailable
    {
        return new SourceUnavailable('The service photos did not answer as expected.', $exception);
    }
}
