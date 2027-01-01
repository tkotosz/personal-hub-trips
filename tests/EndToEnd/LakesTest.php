<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Photos;
use App\Infrastructure\Hub\HubPhotos;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\Json;
use App\Tests\Support\FakePhotosService;
use App\Tests\Support\InventedLap;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** A lake from its file to its laps, through the booted kernel. */
final class LakesTest extends TestCase
{
    public function testALakeThatIsPutInAnswersWithItsLapsAndAsksForPhotosOnce(): void
    {
        $service = new FakePhotosService([]);
        $kernel = TestContainer::kernel([Photos::class => new HubPhotos($service->subgraph())]);
        $kernel->container()->get(InMemoryFiles::class)->files['mirror'] = InventedLap::gpx();
        $kernel->container()->get(InMemoryActivities::class)->activities = array_map(
            static fn (int $day): mixed
                => InventedLap::ride("r$day", "Day $day", "2026-05-0{$day}T09:00:00Z", 40, 12.0, 'around the lake'),
            range(1, 5),
        );

        $saved = self::ask($kernel, 'mutation { saveLake(input: { name: "Mirror Lake", loopMeters: 11000,'
            . ' timeZone: "Europe/London", fileId: "mirror" }) { lake { id sums { count } } userErrors { code } } }')
            ->in('saveLake');
        self::assertSame([], $saved->list('userErrors'));
        self::assertSame(5.0, $saved->in('lake')->in('sums')->number('count'));
        self::assertSame(0, $service->questions, 'nobody wants photos');

        $lakes = self::ask($kernel, '{ lakes { lakes { laps { name photoCount photos { id } } } } }')->in('lakes');
        self::assertSame(
            ['Day 1', 'Day 2', 'Day 3', 'Day 4', 'Day 5'],
            array_map(static fn (Json $lap): string => $lap->text('name'), $lakes->list('lakes')[0]->list('laps')),
        );
        self::assertSame(1, $service->questions, 'how many each lap has, and none was chosen');
    }

    private static function ask(Kernel $kernel, string $query): Json
    {
        $answer = Json::object(Responses::json($kernel->handle(Requests::json('/graphql/admin', ['query' => $query]))));
        self::assertFalse($answer->has('errors'));

        return $answer->in('data');
    }
}
