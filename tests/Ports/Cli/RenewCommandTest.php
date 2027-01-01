<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Error\NoPreviewOfIt;
use App\Application\MakePreview\MakePreview;
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewCopy\RenewCopy;
use App\Application\RenewSiteLakes\Data\NextSiteLakes;
use App\Application\RenewSiteLakes\RenewSiteLakes;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\DrawnLake;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\SiteLakeList;
use App\Domain\Words;
use App\Tests\Support\InventedSite;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Console;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\StandIn;

/** `shares:renew`, one round, stand-ins in place of the use cases. */
final class RenewCommandTest extends TestCase
{
    /** @return iterable<string, array{object, int}> */
    public static function rounds(): iterable
    {
        yield 'nothing to do' => [new NothingToRenew(), 0];
        yield 'removed meanwhile' => [new NoSuchTrip(), 0];
        yield 'out of reach' => [new BrokenPipe(new RuntimeException('out of reach'), 'a step'), 1];
    }

    #[DataProvider('rounds')]
    public function testARound(object $result, int $code): void
    {
        $renew = StandIn::giving($result);
        $preview = StandIn::giving(new NoPreviewOfIt());

        self::assertSame($code, self::round($renew, $preview));
        self::assertEquals(new NextCopy(), $renew->received());
        self::assertEquals(new NextPreview(), $preview->received(), 'there is time for a preview');
    }

    public function testAPreviewWaitsForTheCopies(): void
    {
        $preview = StandIn::giving(new NoPreviewOfIt());

        $code = self::round(StandIn::giving(new ShownTrip(InventedSite::trip(), [], null)), $preview);

        self::assertSame(0, $code);
        // it never ran
        $this->expectException(LogicException::class);
        $preview->received();
    }

    public function testAPreviewThatBreaksBreaksNoRound(): void
    {
        $broken = new BrokenPipe(new RuntimeException('out of reach'), 'a step');

        self::assertSame(0, self::round(StandIn::giving(new NothingToRenew()), StandIn::giving($broken)));
    }

    public function testTheListOfTheLakesComesAfterTheCopiesAndBeforeThePreviews(): void
    {
        $shown = new ShownLakes(new SiteLakeList(Name::fromTrusted('Lakes'), Words::none(), true), []);
        [$list, $preview] = [StandIn::giving($shown), StandIn::giving(new NoPreviewOfIt())];

        self::assertSame(0, self::round(StandIn::giving(new NothingToRenew()), $preview, $list));
        self::assertEquals(new NextSiteLakes(), $list->received());
        self::assertFalse(self::ran($preview));

        // a copy that was made leaves no time for it
        $list = StandIn::giving($shown);
        $lake = InventedSite::lake();
        foreach ([$lake, InventedSite::trip()] as $adventure) {
            $copy = $adventure instanceof Lake
                ? new ShownLake($lake, DrawnLake::of($lake, [], new LapFinder()), [], [], null)
                : new ShownTrip($adventure, [], null);
            self::assertSame(0, self::round(StandIn::giving($copy), $preview, $list));
        }
        self::assertFalse(self::ran($list));
    }

    public function testAListThatBreaksBreaksTheRoundButHoldsUpNoPreview(): void
    {
        $broken = new BrokenPipe(new RuntimeException('out of reach'), 'a step');
        $preview = StandIn::giving(new NoPreviewOfIt());

        self::assertSame(1, self::round(StandIn::giving(new NothingToRenew()), $preview, StandIn::giving($broken)));
        self::assertTrue(self::ran($preview));
    }

    private static function ran(StandIn $useCase): bool
    {
        try {
            $useCase->received();

            return true;
        } catch (LogicException) {
            return false;
        }
    }

    private static function round(StandIn $renew, StandIn $preview, ?StandIn $list = null): int
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([
                RenewCopy::class => $renew,
                RenewSiteLakes::class => $list ?? StandIn::giving(new NothingToRenew()),
                MakePreview::class => $preview,
            ]),
        ]);

        return CommandLines::run(Console::standalone($kernel, 'trips', 'test'), ['shares:renew', '--once'])->code;
    }
}
