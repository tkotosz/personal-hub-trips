<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Activities;
use App\Domain\Clips;
use App\Domain\Files;
use App\Domain\Lakes;
use App\Domain\Photos;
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
use App\Domain\Trails;
use App\Domain\Trips;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryLakes;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemoryPreviewMaker;
use App\Infrastructure\InMemory\InMemoryRecordings;
use App\Infrastructure\InMemory\InMemoryRenewals;
use App\Infrastructure\InMemory\InMemoryShares;
use App\Infrastructure\InMemory\InMemorySite;
use App\Infrastructure\InMemory\InMemorySiteLakes;
use App\Infrastructure\InMemory\InMemoryTrails;
use App\Infrastructure\InMemory\InMemoryTrips;
use App\Tests\Support\TestClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * stores in place of PostgreSQL, activities and photos a test makes up, a clock the tests set, and an
 * SQLite database in memory with the service's tables for what reads the database directly (health,
 * metrics): what the application tests (Behat calls `create()` for each scenario, behat.php), the port
 * tests and the end-to-end tests run on.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $activities = new InMemoryActivities();
        $photos = new InMemoryPhotos();
        $shares = new InMemoryShares();
        $siteLakes = new InMemorySiteLakes();
        $site = new InMemorySite($siteLakes);
        $trips = new InMemoryTrips($shares, $site);
        $files = new InMemoryFiles();
        $clips = new InMemoryClips();
        $clock = new TestClock();

        return Kernel::boot(dirname(__DIR__), [
            Trips::class => $trips,
            TripPlans::class => $trips,
            Trails::class => new InMemoryTrails($site),
            Lakes::class => new InMemoryLakes($site),
            SiteLakes::class => $siteLakes,
            InMemorySiteLakes::class => $siteLakes,
            Shares::class => $shares,
            SitePages::class => $site,
            PublicPages::class => $site,
            Previews::class => $site,
            PreviewMaker::class => InMemoryPreviewMaker::class,
            Renewals::class => new InMemoryRenewals($shares, $site),
            Site::class => new Site('https://example.org'),
            InMemoryFiles::class => $files,
            Files::class => $files,
            InMemoryClips::class => $clips,
            Clips::class => $clips,
            Recordings::class => new InMemoryRecordings(),
            InMemoryActivities::class => $activities,
            Activities::class => $activities,
            InMemoryPhotos::class => $photos,
            Photos::class => $photos,
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the metrics endpoint reads. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE trips (id TEXT)');
        $pdo->exec('CREATE TABLE trails (id TEXT)');
        $pdo->exec('CREATE TABLE trip_shares (trip TEXT)');
        $pdo->exec('CREATE TABLE site_pages (is_on INTEGER)');
        $pdo->exec('CREATE TABLE recordings (activity TEXT)');

        return $pdo;
    }
}
