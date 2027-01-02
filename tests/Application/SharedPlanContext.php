<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\OpenSharedFile\Data\SharedFile;
use App\Application\OpenSharedFile\Data\SharedFileQuery;
use App\Application\OpenSharedFile\OpenSharedFile;
use App\Application\OpenSharedSights\Data\SharedSights;
use App\Application\OpenSharedSights\Data\SharedSightsQuery;
use App\Application\OpenSharedSights\OpenSharedSights;
use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Application\OpenSharedTrip\OpenSharedTrip;
use App\Domain\NoSuchTrip;
use App\Domain\Shares;
use App\Domain\Uuid;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\Json;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** What guests of a shared trip see of its plan (features/share_plan.feature). */
final class SharedPlanContext implements Context
{
    /** Where the trip is or was shared, and what guests knew the file of a scenario by. */
    private string $address = '';
    private string $file = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly Shares $shares,
    ) {
    }

    #[Given('the files :names are in the hub')]
    public function theFilesAreInTheHub(string $names, InMemoryFiles $files): void
    {
        foreach (explode(', ', $names) as $name) {
            $files->files[$name] = "bytes of $name";
        }
    }

    #[Then('guests read the plan :summary with :title on day :number')]
    public function guestsReadThePlan(string $summary, string $title, int $number): void
    {
        Assert::same([$this->plan()->text('summary'), $this->day($number)->text('title')], [$summary, $title]);
    }

    #[Then('guests read no plan')]
    public function guestsReadNoPlan(): void
    {
        Assert::false($this->page()->has('plan'));
        Assert::isInstanceOf($this->sights(), NoSuchTrip::class);
    }

    #[Then('/^guests read that "([^"]+)" is (not )?done$/')]
    public function guestsReadThatItIsDone(string $what, string $not = ''): void
    {
        $todo = $this->plan()->list('todos')[0];
        Assert::same([$todo->text('what'), $todo->isTrue('isDone')], [$what, $not === '']);
    }

    #[Then('/^guests do not read "([^"]+)" or "([^"]+)"$/')]
    public function guestsDoNotRead(string $one, string $other): void
    {
        $content = $this->content();
        Assert::notContains($content, $one);
        Assert::notContains($content, $other);
    }

    #[Then('guests are not told about days off')]
    public function guestsAreNotToldAboutDaysOff(): void
    {
        Assert::notContains($this->content(), 'daysOff');
        Assert::notContains($this->content(), 'workDays');
    }

    #[Then('/^guests get the ride of (\S+) km as the file of day (\d+)$/')]
    public function guestsGetTheFile(string $parts, int $number): void
    {
        $this->file = $this->day($number)->in('route')->in('file')->text('id');
        Assert::eq($this->get($this->file), new SharedFile(OpenPlan::gpx($parts)));
    }

    #[Then('guests get the file of day :number for Garmin with :name')]
    public function guestsGetTheFileForGarmin(int $number, string $name): void
    {
        $file = $this->get($this->day($number)->in('route')->in('garminFile')->text('id'));
        Assert::isInstanceOf($file, SharedFile::class);
        Assert::contains($file->bytes, "<name>$name</name>");
    }

    #[Then('guests get these files of the plan: :names')]
    public function guestsGetTheseFiles(string $names): void
    {
        $files = $this->plan()->list('files');
        Assert::same(implode(', ', array_map(static fn (Json $file): string => $file->text('name'), $files)), $names);
        foreach ($files as $file) {
            Assert::isInstanceOf($this->get($file->in('file')->text('id')), SharedFile::class);
        }
        // and none by the id it has in the hub
        Assert::isInstanceOf($this->get('older-plan.html'), NoSuchTrip::class);
    }

    #[Then('guests see a picture of :name on day :number')]
    public function guestsSeeAPicture(string $name, int $number): void
    {
        $sights = $this->sights();
        Assert::isInstanceOf($sights, SharedSights::class);
        $days = json_decode($sights->json, true);
        Assert::isArray($days);
        $sight = Json::object($days[$number - 1])->list('sights')[0];
        Assert::same($sight->text('name'), $name);
        Assert::stringNotEmpty($sight->text('picture'));
    }

    #[Then('guests can no longer have that file or the pictures')]
    public function guestsCannotHaveThem(): void
    {
        Assert::isInstanceOf($this->get($this->file), NoSuchTrip::class);
        Assert::isInstanceOf($this->sights(), NoSuchTrip::class);
    }

    private function address(): string
    {
        $share = $this->shares->of(Uuid::fromTrusted($this->open->id()));

        return $this->address = $share?->address->asString() ?? $this->address;
    }

    private function get(string $file): mixed
    {
        return $this->pipelines->run(OpenSharedFile::class, new SharedFileQuery($this->address(), $file));
    }

    private function sights(): mixed
    {
        return $this->pipelines->run(OpenSharedSights::class, new SharedSightsQuery($this->address()));
    }

    private function content(): string
    {
        $content = $this->pipelines->run(OpenSharedTrip::class, new SharedTripQuery($this->address()));
        Assert::isInstanceOf($content, SharedContent::class);

        return $content->json;
    }

    private function page(): Json
    {
        return Json::object(json_decode($this->content(), true));
    }

    private function plan(): Json
    {
        return $this->page()->in('plan');
    }

    private function day(int $number): Json
    {
        return $this->plan()->list('days')[$number - 1];
    }
}
