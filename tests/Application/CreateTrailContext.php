<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateTrail\CreateTrail;
use App\Application\CreateTrail\Data\TrailToCreate;
use App\Domain\Trail;
use App\Domain\TrailKind;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\InventedTrail;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CreateTrail use case (features/create_trail.feature), and the files trails are made from. */
final class CreateTrailContext implements Context
{
    private const string FILE = 'trail.gpx';
    /** @var list<array{string, string, float}> of the trail put in last */
    private array $stages = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryFiles $files,
        private readonly OpenTrail $open,
        private readonly LastResult $last,
    ) {
    }

    #[Given('/^the trail "([^"]+)" (on foot|by bike), with the stages:$/')]
    public function theTrail(string $name, string $how, TableNode $stages): void
    {
        $this->stages = self::stages($stages);
        $this->files->files[self::FILE] = InventedTrail::gpx($this->stages);
        $this->make($name, $how, self::FILE);
        Assert::isInstanceOf($this->last->value, Trail::class);
    }

    #[Given('its stamps are at:')]
    public function itsStamps(TableNode $stamps): void
    {
        $this->files->files[self::FILE] = InventedTrail::gpx($this->stages, array_map(
            static fn (array $row): array => [
                self::text($row, 'name'),
                (float) self::text($row, 'km'),
                (float) self::text($row, 'away'),
            ],
            $stamps->getHash(),
        ));
        $this->make($this->open->trail?->name->asString() ?? '', 'on foot', self::FILE);
        Assert::isInstanceOf($this->last->value, Trail::class);
    }

    #[Given('the file :file with a trail of the stages:')]
    public function theFile(string $file, TableNode $stages): void
    {
        $this->files->files[$file] = InventedTrail::gpx(self::stages($stages));
    }

    #[Given('/^the file "([^"]+)" with ((?!a trail of).+)$/')]
    public function theFileWith(string $file, string $what): void
    {
        $stage = InventedTrail::gpx([['1', 'North Gate, Mill', 10.0]]);
        $this->files->files[$file] = match ($what) {
            'no GPX in it' => 'Dear diary',
            'XML of something else' => '<html><trk><name>North Gate</name></trk></html>',
            'half of a trail, cut off' => substr($stage, 0, -30),
            'no tracks' => InventedTrail::gpx([]),
            'a stage that goes nowhere' => InventedTrail::gpx([['1', 'North Gate', 0.0]]),
            'a stage without a name' => InventedTrail::gpx([['1', ' ', 10.0]]),
            'a stage without heights' => str_replace('ele>', 'hdop>', $stage),
            'stage 2 before stage 1' => InventedTrail::gpx([['2', 'Mill, Lake', 10.0], ['1', 'Gate, Mill', 10.0]]),
            default => throw new LogicException("There is no such file: $what"),
        };
    }

    #[When('/^the owner puts in the trail "([^"]*)" (on foot|by bike) from "([^"]+)"$/')]
    public function theOwnerPutsIn(string $name, string $how, string $file): void
    {
        $this->make($name, $how, $file);
    }

    private function make(string $name, string $how, string $file): void
    {
        $made = $this->pipelines->run(CreateTrail::class, new TrailToCreate(
            $name,
            $how === 'on foot' ? TrailKind::OnFoot : TrailKind::ByBike,
            'Europe/London',
            $file,
        ));
        $this->last->value = $made;
        $this->open->trail = $made instanceof Trail ? $made : null;
    }

    /** @return list<array{string, string, float}> */
    private static function stages(TableNode $table): array
    {
        return array_map(static fn (array $row): array => [
            self::text($row, 'number'),
            self::text($row, 'name'),
            (float) self::text($row, 'km'),
        ], $table->getHash());
    }

    /** @param array<array-key, mixed> $row */
    private static function text(array $row, string $column): string
    {
        return is_string($row[$column] ?? null) ? $row[$column] : '';
    }
}
