<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Renew;

use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Error\NoPreviewOfIt;
use App\Application\MakePreview\MakePreview;
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\RenewCopy;
use App\Application\RenewSiteLakes\Data\NextSiteLakes;
use App\Application\RenewSiteLakes\RenewSiteLakes;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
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
 * A round that made no such copy makes the list of the lakes on the owner's site anew, if it is due, else a preview of
 * a page there: the copies never wait for the previews, and one that could not be made breaks no round.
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
            return $this->renew();
        } finally {
            $scope->detach();
        }
    }

    private function renew(): bool
    {
        $copy = $this->pipelines->run(RenewCopy::class, new NextCopy());
        if ($copy instanceof ShownTrip || $copy instanceof ShownTrail || $copy instanceof ShownLake) {
            return true;
        }
        $list = $this->pipelines->run(RenewSiteLakes::class, new NextSiteLakes());
        if (!$list instanceof ShownLakes) {
            $this->preview();
        }
        $worked = $this->worked($copy, 'The copy of a trip, a trail or a lake for others could not be made: {message}');

        return $this->worked($list, 'The list of the lakes for the owner\'s site could not be made: {message}')
            && $worked;
    }

    /** @param string $failed what the log says when it broke */
    private function worked(object $result, string $failed): bool
    {
        if ($result instanceof BrokenPipe) {
            $this->logger->error($failed, [
                'message' => $result->exception->getMessage(),
                'exception' => $result->exception,
            ]);
        }

        return !$result instanceof BrokenPipe;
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
