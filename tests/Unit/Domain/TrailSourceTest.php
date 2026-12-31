<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidValue;
use App\Domain\TrailSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrailSourceTest extends TestCase
{
    /** @return iterable<array{string}> */
    public static function websites(): iterable
    {
        yield ['https://lanterns.example.org'];
        yield ['https://lanterns.example.org/'];
        yield ['https://lanterns.example.org:8443/the-way/?lang=en&part=1#rules'];
        yield ['https://lanterns.example.org?lang=en'];
        yield ['https://lanterns.example.org/@club/way%20one'];
        yield ['https://lámpás.example.org/út'];
        yield ['https://lanterns.example.org/' . str_repeat('a', 271)];
    }

    #[DataProvider('websites')]
    public function testAWebsite(string $url): void
    {
        $source = TrailSource::from('  Lantern Club ', $url);

        self::assertInstanceOf(TrailSource::class, $source);
        self::assertSame(['Lantern Club', $url], [$source->name->asString(), $source->url()]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function mistakes(): iterable
    {
        $url = 'https://lanterns.example.org/';
        yield 'no name' => [" \t", $url];
        yield 'a name that is too long' => [str_repeat('é', 121), $url];
        yield 'nothing' => ['Lantern Club', ''];
        yield 'no scheme' => ['Lantern Club', 'lanterns.example.org'];
        yield 'http' => ['Lantern Club', 'http://lanterns.example.org/'];
        yield 'a script' => ['Lantern Club', 'javascript:alert(1)//https://lanterns.example.org/'];
        yield 'no host' => ['Lantern Club', 'https:///way'];
        yield 'a host of one part' => ['Lantern Club', 'https://lanterns/'];
        yield 'a user name' => ['Lantern Club', 'https://club@lanterns.example.org/'];
        yield 'a user name and a password' => ['Lantern Club', 'https://club:secret@lanterns.example.org/'];
        yield 'a user name that looks like a host' => ['Lantern Club', 'https://lanterns.example.org:1@example.com/'];
        yield 'a backslash' => ['Lantern Club', 'https://lanterns.example.org\@example.com/'];
        yield 'a space' => ['Lantern Club', 'https://lanterns.example.org/the way'];
        yield 'a line break at the end' => ['Lantern Club', "$url\n"];
        yield 'a character nobody sees' => ['Lantern Club', "{$url}\u{202E}way"];
        yield 'a quote' => ['Lantern Club', "$url\""];
        yield 'too long' => ['Lantern Club', $url . str_repeat('a', 272)];
    }

    #[DataProvider('mistakes')]
    public function testWhatIsNone(string $name, string $url): void
    {
        $why = TrailSource::from($name, $url);

        self::assertInstanceOf(InvalidValue::class, $why);
        self::assertSame(['source', 'INVALID_SOURCE'], [$why->field, $why->code]);
    }
}
