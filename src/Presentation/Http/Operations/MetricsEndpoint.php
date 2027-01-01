<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `trips_…`, read from the
 * database at each scrape.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP trips_trips Trips the owner made.',
            '# TYPE trips_trips gauge',
            'trips_trips ' . $this->count('SELECT COUNT(*) FROM trips'),
            '# HELP trips_trails Trails the owner put in.',
            '# TYPE trips_trails gauge',
            'trips_trails ' . $this->count('SELECT COUNT(*) FROM trails'),
            '# HELP trips_shared Trips everyone with the address can see.',
            '# TYPE trips_shared gauge',
            'trips_shared ' . $this->count('SELECT COUNT(*) FROM trip_shares'),
            '# HELP trips_on_site Trips, trails and pages of lakes on the owner\'s site.',
            '# TYPE trips_on_site gauge',
            'trips_on_site ' . $this->count('SELECT COUNT(*) FROM site_pages WHERE is_on = 1'),
            '# HELP trips_recordings Activities whose recordings were read and kept.',
            '# TYPE trips_recordings gauge',
            'trips_recordings ' . $this->count('SELECT COUNT(*) FROM recordings'),
        ]) . "\n";
    }

    /** @param literal-string $sql */
    private function count(string $sql): int
    {
        $count = $this->pdo->query($sql);

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
