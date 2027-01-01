<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPlan\Data\PlanQuery;
use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\ShowPlan\ShowPlan;
use App\Domain\Plan\PlanDay;
use App\Tests\Support\InventedRide;
use Behat\Gherkin\Node\TableNode;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;
use function Safe\preg_replace;

/** What is planned for the trip a scenario is about, as it is now, and how scenarios write a plan down. */
final readonly class OpenPlan
{
    public function __construct(private Pipelines $pipelines, private OpenTrip $open)
    {
    }

    public function shown(): ShownPlan
    {
        $shown = $this->pipelines->run(ShowPlan::class, new PlanQuery($this->open->id()));
        Assert::isInstanceOf($shown, ShownPlan::class);

        return $shown;
    }

    public function day(int $number): PlanDay
    {
        return $this->shown()->plan->day($number);
    }

    /**
     * A table of names and JSON values.
     *
     * @return array<string, mixed>
     */
    public static function fields(TableNode $table): array
    {
        return array_map(
            self::value(...),
            array_filter($table->getRowsHash(), is_string(...)),
        );
    }

    /** JSON in which "GPX 0-10, 15-20" is a ride and "a picture of a mill" a picture. */
    public static function value(string $json): mixed
    {
        return self::read(json_decode($json, true));
    }

    private static function read(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::read(...), $value),
            is_string($value) && str_starts_with($value, 'GPX ') => self::gpx(substr($value, 4)),
            is_string($value) && str_starts_with($value, 'a picture of ')
                => InventedRide::picture(substr($value, 13)),
            default => $value,
        };
    }

    /** @param string $parts kilometers, such as 0-10, 15-20; or "0-10 without heights" */
    public static function gpx(string $parts): string
    {
        if (str_ends_with($parts, ' without heights')) {
            return preg_replace('~<ele>.*?</ele>~', '', self::gpx(substr($parts, 0, -16)));
        }

        return InventedRide::gpx(...array_map(floatval(...), explode('-', str_replace(', ', '-', $parts))));
    }
}
