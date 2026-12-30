<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\RenewShare\Data\NextShare;
use App\Application\RenewShare\Error\NothingToRenew;
use App\Application\RenewShare\RenewShare;
use App\Domain\NoSuchTrip;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Console;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\StandIn;

/** `shares:renew`, one round, a stand-in in place of the use case. */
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
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([
                RenewShare::class => $renew,
            ]),
        ]);

        self::assertSame(
            $code,
            CommandLines::run(Console::standalone($kernel, 'trips', 'test'), ['shares:renew', '--once'])->code,
        );
        self::assertEquals(new NextShare(), $renew->received());
    }
}
