<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Renew;

use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Error\NoPreviewOfIt;
use App\Application\MakePreview\MakePreview;
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\RenewCopy;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use Generator;
use OpenTelemetry\Context\Context;
use Psr\Log\LoggerInterface;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * One copy a round. A round that broke (the database or a service out of reach) is followed by a wait that gets longer
 * each time; after LIMIT in a row the command ends with a failure, so its container starts again with new connections.
 *
 * A round that made no copy makes a preview of a page on the owner's site instead: the copies never wait for those, and
 * one that could not be made breaks no round.
 */
final readonly class RenewInRounds
{
    private const int LIMIT = 5;
    /** seconds to wait after a broken round, times how many broke in a row */
    private const int WAIT = 60;

    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    /** @return Generator<int, RoundDone, mixed, Outcome> */
    #[Effects]
    public function __invoke(RenewInput $input): Generator
    {
        $broken = 0;
        for ($number = 1;; ++$number) {
            $broken = $this->round() ? 0 : $broken + 1;
            if ($broken >= self::LIMIT || ($broken > 0 && $input->once)) {
                return Outcome::failure("$broken rounds broke in a row: stopping");
            }
            if ($input->once || (yield from Ask::for(new RoundDone($number))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $number rounds");
            }
            sleep($broken > 0 ? self::WAIT * $broken : $input->pause);
        }
    }

    /** @return bool whether it worked, also when there was nothing to do */
    private function round(): bool
    {
        // on the root context: each round starts a trace of its own
        $scope = Context::getRoot()->activate();
        try {
            $result = $this->pipelines->run(RenewCopy::class, new NextCopy());
            if (!$result instanceof ShownTrip && !$result instanceof ShownTrail) {
                $this->preview();
            }
        } finally {
            $scope->detach();
        }
        if ($result instanceof BrokenPipe) {
            $this->logger->error('The copy of a trip or a trail for others could not be made: {message}', [
                'message' => $result->exception->getMessage(),
                'exception' => $result->exception,
            ]);

            return false;
        }

        return true;
    }

    private function preview(): void
    {
        $result = $this->pipelines->run(MakePreview::class, new NextPreview());
        if ($result instanceof BrokenPipe || $result instanceof NoPreviewOfIt) {
            $this->logger->warning('A preview for the owner\'s site could not be made, it is tried again: {message}', [
                'message' => $result instanceof BrokenPipe
                    ? $result->exception->getMessage()
                    : 'the large picture is not there, or is none',
                ...($result instanceof BrokenPipe ? ['exception' => $result->exception] : []),
            ]);
        }
    }
}
