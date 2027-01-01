<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\FillPlan\Data\PlanToFill;
use App\Application\FillPlan\FillPlan;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistake;
use App\Domain\Plan\PlanMistakes;
use App\Presentation\Cli\Fill\StandardInput;
use App\Tests\Support\InventedSite;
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

/** `plans:fill`, a stand-in in place of the use case. */
final class FillCommandTest extends TestCase
{
    public function testItGivesTheIdOfTheTrip(): void
    {
        $fill = StandIn::giving(InventedSite::trip());

        $ran = self::fill($fill, '{"plan": {"sleep": "Tent"}}');

        self::assertSame([0, InventedSite::trip()->id->asString()], [$ran->code, trim($ran->output)]);
        self::assertSame('', $ran->errors);
        self::assertEquals(new PlanToFill(['plan' => ['sleep' => 'Tent']], null, false), $fill->received());
    }

    public function testATripThatIsThere(): void
    {
        $fill = StandIn::giving(new NoSuchTrip());

        $ran = self::fill($fill, '{}', '--trip=x', '--again');

        self::assertEquals(new PlanToFill([], 'x', true), $fill->received());
        self::assertSame(1, $ran->code);
        self::assertStringContainsString('There is no such trip', $ran->errors);
    }

    public function testEverythingThatIsWrong(): void
    {
        $ran = self::fill(StandIn::giving(new PlanMistakes(
            new PlanMistake(['days', '2', 'route', 'line'], 'INVALID', 'This is no line.'),
            new PlanMistake([], 'PLANNED', 'It is planned.'),
        )), '{}');

        self::assertSame([2, ''], [$ran->code, $ran->output]);
        self::assertStringContainsString('days.2.route.line: This is no line. (INVALID)', $ran->errors);
        self::assertStringContainsString('the document: It is planned. (PLANNED)', $ran->errors);
    }

    public function testWhatIsNoJson(): void
    {
        $ran = self::fill(StandIn::giving(new NoSuchTrip()), '{"plan": ');

        self::assertSame(1, $ran->code);
        self::assertStringContainsString('no JSON', $ran->errors);
    }

    public function testAStoreThatIsDown(): void
    {
        $ran = self::fill(StandIn::giving(new BrokenPipe(new RuntimeException('out of reach'), 'a step')), '{}');

        self::assertSame(1, $ran->code);
        self::assertStringContainsString('out of reach', $ran->errors);
    }

    private static function fill(StandIn $fill, string $document, string ...$options): CommandLineResult
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines
                => new Pipelines($c)->with([FillPlan::class => $fill]),
            StandardInput::class => new StandardInput('data:text/plain;base64,' . base64_encode($document)),
        ]);

        return CommandLines::run(
            Console::standalone($kernel, 'trips', 'test'),
            ['plans:fill', ...array_values($options)],
        );
    }
}
