<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function names(): iterable
    {
        yield ['Silver Coast', 'silver-coast-2026'];
        yield ['  Silver   Coast!  ', 'silver-coast-2026'];
        yield ['Silver Coast 2026', 'silver-coast-2026'];
        yield ['2025: Silver Coast', '2025-silver-coast-2026'];
        yield ['Árvíztűrő Tükörfúrógép', 'arvizturo-tukorfurogep-2026'];
        yield ["A\u{301}rvi\u{301}z", 'arviz-2026'];
        yield ['Łódź & Straße', 'lodz-strasse-2026'];
        yield ["Owl's Rock", 'owls-rock-2026'];
        yield ['山', 'trip-2026'];
        yield [str_repeat('long ', 24), str_repeat('long-', 14) . '2026'];
    }

    #[DataProvider('names')]
    public function testMadeFromANameAndItsYear(string $name, string $slug): void
    {
        self::assertSame(
            $slug,
            Slug::suggested(Name::fromTrusted($name), Day::fromTrusted('2026-05-01'), 'trip')->asString(),
        );
    }

    public function testWithoutAYearWhileItHasNotBegun(): void
    {
        self::assertSame('silver-way', Slug::suggested(Name::fromTrusted('Silver Way'), null, 'trail')->asString());
    }

    public function testAnotherOneLikeIt(): void
    {
        self::assertSame('silver-coast-2', Slug::fromTrusted('silver-coast')->numbered(2)->asString());
        $longest = Slug::fromTrusted(str_repeat('a', 77) . '-bc')->numbered(12)->asString();
        self::assertSame(str_repeat('a', 77) . '-12', $longest);
    }

    /** @return iterable<array{string, bool}> */
    public static function written(): iterable
    {
        yield ['silver-coast-2026', true];
        yield ['7', true];
        yield [str_repeat('a', 80), true];
        yield [str_repeat('a', 81), false];
        yield ['', false];
        yield ['-silver', false];
        yield ['silver-', false];
        yield ['silver--coast', false];
        yield ['Silver', false];
        yield ['silver coast', false];
        yield ['süd', false];
        yield ["silver\n", false];
        yield ['../silver', false];
    }

    #[DataProvider('written')]
    public function testWhatIsOne(string $written, bool $isOne): void
    {
        self::assertSame($isOne, !Slug::from($written) instanceof InvalidValue);
    }
}
