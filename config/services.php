<?php

declare(strict_types=1);

use App\Domain\Activities;
use App\Domain\Clips;
use App\Domain\Files;
use App\Domain\Lakes;
use App\Domain\Photos;
use App\Domain\Plan\PlannedGpx;
use App\Domain\Plan\TripPlans;
use App\Domain\PreviewMaker;
use App\Domain\Previews;
use App\Domain\PublicPages;
use App\Domain\Recordings;
use App\Domain\Renewals;
use App\Domain\Shares;
use App\Domain\Site;
use App\Domain\SiteLakes;
use App\Domain\SitePages;
use App\Domain\TrailFiles;
use App\Domain\Trails;
use App\Domain\Trips;
use App\Infrastructure\Gpx\DomPlannedGpx;
use App\Infrastructure\Gpx\GpxTrailFiles;
use App\Infrastructure\Hub\HubActivities;
use App\Infrastructure\Hub\HubClips;
use App\Infrastructure\Hub\HubFiles;
use App\Infrastructure\Hub\HubPhotos;
use App\Infrastructure\Hub\Subgraph;
use App\Infrastructure\Pictures\VipsPreviews;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresLakes;
use App\Infrastructure\Postgres\PostgresPreviews;
use App\Infrastructure\Postgres\PostgresPublicPages;
use App\Infrastructure\Postgres\PostgresRecordings;
use App\Infrastructure\Postgres\PostgresRenewals;
use App\Infrastructure\Postgres\PostgresShares;
use App\Infrastructure\Postgres\PostgresSiteLakes;
use App\Infrastructure\Postgres\PostgresSitePages;
use App\Infrastructure\Postgres\PostgresTrails;
use App\Infrastructure\Postgres\PostgresTripPlans;
use App\Infrastructure\Postgres\PostgresTrips;
use App\Infrastructure\SystemClock;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\GraphQL\TripFields;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

// a setting with a value of its own when it is not set, or empty
$setting = static fn (Container $c, string $name, string $otherwise): string
    => $c->get(Environment::class)->variable($name) ?: $otherwise;

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database: the trips, trails and lakes, what others see of them (guests, and visitors of the owner's site),
    // and what was read once from the activities' files
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    Trips::class => PostgresTrips::class,
    TripPlans::class => PostgresTripPlans::class,
    Trails::class => PostgresTrails::class,
    Lakes::class => PostgresLakes::class,
    Shares::class => PostgresShares::class,
    SitePages::class => PostgresSitePages::class,
    SiteLakes::class => PostgresSiteLakes::class,
    PublicPages::class => PostgresPublicPages::class,
    Renewals::class => PostgresRenewals::class,
    Previews::class => PostgresPreviews::class,
    Recordings::class => PostgresRecordings::class,

    // the activities, the towns they reached and the photos: the platform's own services, asked with this
    // service's token
    // one client for the three, as only the requests of one and the same client run at the same time
    HttpClientInterface::class => static fn (): HttpClientInterface => HttpClient::create(),
    Activities::class => static fn (Container $c): Activities => new HubActivities(
        new Subgraph(
            $c->get(HttpClientInterface::class),
            $setting($c, 'ACTIVITIES_URL', 'http://activities:8080/graphql/admin'),
            $required($c, 'SERVICE_TOKEN'),
        ),
        new Subgraph(
            $c->get(HttpClientInterface::class),
            $setting($c, 'EXPLORE_URL', 'http://explore:8080/graphql/admin'),
            $required($c, 'SERVICE_TOKEN'),
        ),
    ),
    Photos::class => static fn (Container $c): Photos => new HubPhotos(new Subgraph(
        $c->get(HttpClientInterface::class),
        $setting($c, 'PHOTOS_URL', 'http://photos:8080/graphql/admin'),
        $required($c, 'SERVICE_TOKEN'),
    )),
    // the lines of trails and the large pictures others see: files of the platform's service files
    TrailFiles::class => GpxTrailFiles::class,
    PlannedGpx::class => DomPlannedGpx::class,
    Files::class => static fn (Container $c): Files => new HubFiles(
        HttpClient::create(),
        $setting($c, 'FILES_URL', 'http://files:8080'),
        $required($c, 'SERVICE_TOKEN'),
    ),
    // the clips of videos others see, from the same service
    Clips::class => static fn (Container $c): Clips => new HubClips(
        HttpClient::create(),
        $setting($c, 'FILES_URL', 'http://files:8080'),
        $required($c, 'SERVICE_TOKEN'),
    ),
    // the pictures for links to the owner's site, made with vips
    PreviewMaker::class => VipsPreviews::class,
    ClockInterface::class => SystemClock::class,

    // where guests open a shared trip
    TripFields::class => static fn (Container $c): TripFields => new TripFields(
        $setting($c, 'SHARE_BASE_URL', 'https://share.localhost'),
    ),

    // the owner's site; empty: the hub has none, and nothing is put on it
    Site::class => static fn (Container $c): Site => new Site($setting($c, 'SITE_BASE_URL', '')),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'trips',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'trips'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume where it runs). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
