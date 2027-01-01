<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\OpenPublicClip\Data\PublicClipQuery;
use App\Application\OpenPublicClip\OpenPublicClip;
use App\Application\OpenSharedClip\Data\SharedClipQuery;
use App\Application\OpenSharedClip\OpenSharedClip;
use App\Domain\AdventureId;
use App\Domain\AdventureKind;
use App\Domain\ClipPart;
use App\Domain\NoSuchPage;
use App\Domain\NoSuchTrip;
use App\Domain\Photo;
use App\Domain\PublicPages;
use App\Domain\Shares;
use App\Domain\SitePages;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Json;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of the clips of videos: asked for, made, and played by others (features/play_videos.feature). */
final class ClipsContext implements Context
{
    /** The address guests played the video at. */
    private string $address = '';
    /** What guests or visitors played it by. */
    private string $video = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $trip,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryClips $clips,
        private readonly Shares $shares,
        private readonly SitePages $pages,
        private readonly PublicPages $public,
    ) {
    }

    #[Given('the clip of the video of :time is made')]
    public function theClipIsMade(string $time): void
    {
        $video = $this->videoOf($time);
        $this->photos->photos[$video->id->asString()] = new Photo(
            $video->id,
            $video->takenAt,
            $video->isVideo,
            $video->position,
            $video->width,
            $video->height,
            $video->largeFile,
            $this->photos->photos[$video->id->asString()]->thumbnail,
            'clip-1',
        );
        $this->clips->clips = ['clip-1' => 'moving', 'clip-2' => 'not of this trip'];
    }

    #[Given('its video was chosen before there were clips')]
    public function itWasChosenBefore(): void
    {
        $this->photos->wantedClips = [];
    }

    #[Then('a clip is asked for of the video of :time')]
    public function aClipIsAskedFor(string $time): void
    {
        Assert::same($this->photos->wantedClips, [$this->videoOf($time)->id->asString()]);
    }

    #[Then('/^a clip is asked for of the video (\d+)$/')]
    public function aClipIsAskedForOfNumber(int $number): void
    {
        Assert::same($this->photos->wantedClips, ["photo-$number"]);
    }

    #[Then('no clip is asked for')]
    public function noClipIsAskedFor(): void
    {
        Assert::same($this->photos->wantedClips, []);
    }

    #[Then('/^(guests|visitors) see 2 photos and no video to play$/')]
    public function thereIsNoVideoToPlay(string $who): void
    {
        $photos = $this->photosFor($who);
        Assert::count($photos, 2);
        foreach ($photos as $photo) {
            Assert::false($photo->isTrue('hasClip'));
            Assert::true(self::isNone($this->play($who, $photo->text('id'))));
        }
    }

    #[Then('/^(guests|visitors) play the video$/')]
    public function theyPlayIt(string $who): void
    {
        $this->address = $this->shares->of($this->trip->trip()->id)?->address->asString() ?? '';
        [$photo, $video] = $this->photosFor($who);
        Assert::same([$photo->isTrue('hasClip'), $video->isTrue('hasClip')], [false, true]);
        $this->video = $video->text('id');
        Assert::eq($this->play($who, $this->video), new ClipPart(null, 6, 6, ['moving']));
    }

    #[Then('/^(guests|visitors) can play nothing else$/')]
    public function theyCanPlayNothingElse(string $who): void
    {
        // neither a file by its own id nor a photo
        foreach (['clip-1', 'clip-2', $this->photosFor($who)[0]->text('id')] as $name) {
            Assert::true(self::isNone($this->play($who, $name)));
        }
    }

    #[Then('/^(guests|visitors) can no longer play the video$/')]
    public function theyCanNoLongerPlayIt(string $who): void
    {
        Assert::notSame($this->video, '');
        Assert::true(self::isNone($this->play($who, $this->video)));
    }

    private function play(string $who, string $name): mixed
    {
        return $who === 'guests'
            ? $this->pipelines->run(OpenSharedClip::class, new SharedClipQuery($this->address, $name))
            : $this->pipelines->run(OpenPublicClip::class, new PublicClipQuery($name));
    }

    private static function isNone(mixed $answer): bool
    {
        return $answer instanceof NoSuchTrip || $answer instanceof NoSuchPage;
    }

    /** @return list<Json> those of the first day, as others see them */
    private function photosFor(string $who): array
    {
        $trip = $this->trip->trip()->id;
        $share = $this->shares->of($trip);
        $page = $this->pages->of(AdventureId::trip($trip));
        $content = match (true) {
            $who === 'guests' && $share !== null => $this->shares->contentAt($share->address),
            $who === 'visitors' && $page !== null => $this->public->contentAt($page->slug, AdventureKind::Trip)?->json,
            default => null,
        };

        return Json::object(json_decode($content ?? throw new LogicException("There is nothing for $who"), true))
            ->list('days')[0]->list('photos');
    }

    private function videoOf(string $time): Photo
    {
        $zone = $this->trip->trip()->zone->zone();

        return array_find(
            $this->photos->photos,
            static fn (Photo $photo): bool
                => $photo->isVideo && $photo->takenAt->setTimezone($zone)->format('H:i') === $time,
        ) ?? throw new LogicException("There is no video of $time");
    }
}
