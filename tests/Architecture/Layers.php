<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMText;
use Exception;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Throwable;
use Turnout\Pipeline\DomainError;
use WeakMap;
use XMLReader;

/**
 * The layers keep to themselves, checked by PHPStan (phpat; registered in phpstan.dist.neon).
 * The domain, the application and the adapters may use only what is listed for them: a package
 * or a class of PHP's that isn't listed fails, on purpose (add it here when a layer needs it).
 * The ways in (HTTP, the console) don't use each other.
 */
final class Layers
{
    public function testTheDomainUsesOnlyItself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                Selector::classname(Throwable::class),
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(SafeDateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
                Selector::classname(BackedEnum::class),
                // an answer that is waited for later (Asked)
                Selector::classname(Closure::class),
                // a value that can't be made (InvalidValue) is a domain error, as the pipeline knows them
                Selector::classname(DomainError::class),
                // what was worked out of a value once, for as long as there is that value (LapFinder)
                Selector::classname(WeakMap::class),
            )
            ->because('the domain is what the other layers build on');
    }

    public function testTheApplicationUsesOnlyTheDomainAndThePipeline(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Application'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Application'),
                Selector::inNamespace('Turnout\Pipeline'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                Selector::classname(DateTimeImmutable::class),
                // the time, from the clock the container gives
                Selector::classname(ClockInterface::class),
            )
            ->because('a use case takes a command and gives a domain result; it knows no way in, no adapter');
    }

    public function testTheAdaptersUseOnlyTheDomain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Infrastructure'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Infrastructure'),
                // the database, and the clock the use cases read the time from
                Selector::classname(PDO::class),
                Selector::classname(PDOException::class),
                Selector::classname(ClockInterface::class),
                Selector::inNamespace('Safe'),
                // the lines of trails are read with it
                Selector::classname(XMLReader::class),
                // and the places in GPX files of plans are changed with it
                Selector::classname(DOMDocument::class),
                Selector::classname(DOMElement::class),
                Selector::classname(DOMText::class),
                // the platform's services are asked with it
                Selector::inNamespace('Symfony\Contracts\HttpClient'),
                Selector::classname(Exception::class),
                Selector::classname(RuntimeException::class),
                Selector::classname(InvalidArgumentException::class),
                Selector::classname(Throwable::class),
                Selector::classname(Closure::class),
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
                // what a change of a trip can give (`Trips::change()`)
                Selector::classname(DomainError::class),
            )
            ->because('an adapter implements a domain interface; the container picks it');
    }

    public function testTheHttpWayInKnowsNothingOfTheOthers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Http'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Symfony\Component\Console'),
                Selector::inNamespace('Turnout\Console'),
                Selector::inNamespace('App\Presentation\Cli'),
            )
            ->because('each way in stands on its own');
    }

    public function testTheConsoleWayInKnowsNothingOfHttp(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Cli'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Psr\Http'),
                Selector::inNamespace('Turnout\Http'),
                Selector::inNamespace('App\Presentation\Http'),
            )
            ->because('each way in stands on its own');
    }
}
