<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\CheckPlans\CheckPlans;
use App\Application\CheckPlans\Data\CheckedPlans;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Console;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\CommandLineResult;
use Turnout\Testing\CommandLines;
use Turnout\Testing\StandIn;

/** `plans:check`, a stand-in in place of the use case. */
final class CheckCommandTest extends TestCase
{
    public function testAllAreAsInTheirFiles(): void
    {
        $ran = self::check(new CheckedPlans(5, [], 2));

        self::assertSame(0, $ran->code);
        self::assertStringContainsString(
            '5 ways are as in their files, 0 are not, 2 have a line without a file',
            $ran->output,
        );
    }

    public function testOneIsNot(): void
    {
        $ran = self::check(new CheckedPlans(5, [['trip' => 't1', 'day' => 3, 'way' => 0, 'what' => 'points']], 0));

        self::assertSame(1, $ran->code);
        self::assertStringContainsString('Not as in its file: trip t1, day 3, way 0: points', $ran->errors);
    }

    public function testAStoreThatIsDown(): void
    {
        $ran = self::check(new BrokenPipe(new RuntimeException('out of reach'), 'a step'));

        self::assertSame(1, $ran->code);
        self::assertStringContainsString('out of reach', $ran->errors);
    }

    private static function check(object $result): CommandLineResult
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines
                => new Pipelines($c)->with([CheckPlans::class => StandIn::giving($result)]),
        ]);

        return CommandLines::run(Console::standalone($kernel, 'trips', 'test'), ['plans:check']);
    }
}
