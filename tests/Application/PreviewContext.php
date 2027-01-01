<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Error\NothingToMake;
use App\Application\MakePreview\MakePreview;
use App\Application\OpenPublicPage\Data\PublicPageQuery;
use App\Application\OpenPublicPage\OpenPublicPage;
use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Domain\AdventureKind;
use App\Domain\NoSuchPage;
use App\Domain\Photo;
use App\Domain\PublicPage;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemoryPreviewMaker;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the MakePreview use case (features/make_preview.feature). */
final class PreviewContext implements Context
{
    private const string SLUG = 'silver-coast-2026';

    /** What visitors knew the first preview by. */
    private ?string $first = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $trip,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryFiles $files,
    ) {
    }

    #[Given('/^the photo of "([^"]+)" has (?:no large picture|the large picture "([^"]+)")$/')]
    public function thePhotoHas(string $time, ?string $picture = null): void
    {
        foreach ($this->photos->photos as $id => $photo) {
            if ($photo->takenAt->setTimezone($this->trip->trip()->zone->zone())->format('H:i') === $time) {
                $this->photos->photos[$id] = new Photo(
                    $photo->id,
                    $photo->takenAt,
                    $photo->isVideo,
                    $photo->position,
                    $photo->width,
                    $photo->height,
                    $picture,
                    $photo->thumbnail,
                );
            }
        }
        if ($picture !== null) {
            $this->files->files[$picture] = $picture;
        }
    }

    #[Given('/^the large picture "([^"]+)" (is there|is not there|cannot be read|is out of reach)$/')]
    public function theLargePictureIs(string $picture, string $how): void
    {
        $this->files->notForUs = $how === 'is out of reach' ? [$picture] : [];
        unset($this->files->files[$picture]);
        if ($how !== 'is not there') {
            $this->files->files[$picture] = $how === 'cannot be read' ? InMemoryPreviewMaker::UNREADABLE : $picture;
        }
    }

    #[When('/^(\d+) minutes have passed$/')]
    public function minutesHavePassed(int $minutes, TestClock $clock): void
    {
        $clock->pass(60 * $minutes);
    }

    #[When('the next preview is made')]
    public function theNextOneIsMade(): void
    {
        Assert::notInstanceOf($this->make(), NothingToMake::class);
        $this->first ??= $this->page()->preview;
    }

    #[Then('no preview has to be made')]
    public function nothingToMake(): void
    {
        Assert::isInstanceOf($this->make(), NothingToMake::class);
    }

    #[Then('/^a link to the trip has (?:no picture|the picture "([^"]+)")$/')]
    public function aLinkHas(?string $picture = null): void
    {
        $preview = $this->page()->preview;
        Assert::same($preview !== null, $picture !== null);
        if ($preview !== null) {
            Assert::eq($this->look($preview), new OpenedPicture("preview of $picture", 'image/jpeg'));
        }
    }

    #[Then("visitors can't have the preview there was")]
    public function visitorsCannotHaveIt(): void
    {
        Assert::notNull($this->first);
        Assert::isInstanceOf($this->look($this->first), NoSuchPage::class);
    }

    private function make(): mixed
    {
        return $this->pipelines->run(MakePreview::class, new NextPreview());
    }

    private function page(): PublicPage
    {
        $page = $this->pipelines->run(OpenPublicPage::class, new PublicPageQuery(self::SLUG, AdventureKind::Trip));
        Assert::isInstanceOf($page, PublicPage::class);

        return $page;
    }

    private function look(string $name): mixed
    {
        return $this->pipelines->run(OpenPublicPicture::class, new PublicPictureQuery($name, 'preview'));
    }
}
