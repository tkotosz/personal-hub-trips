<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Plan;

use App\Domain\Plan\Given;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\PlanPicture;
use ArrayObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a picture of a sight can be. */
final class PlanPictureTest extends TestCase
{
    public function testTheLargestOne(): void
    {
        $picture = self::read(self::webp(100 * 1024));

        self::assertInstanceOf(PlanPicture::class, $picture);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $picture->name);
        self::assertSame(self::webp(100 * 1024), $picture->webp);
    }

    /** @return iterable<string, array{string, string}> */
    public static function none(): iterable
    {
        yield 'too large' => [self::webp(100 * 1024 + 1), 'TOO_LARGE'];
        yield 'another kind' => [base64_encode("\x89PNG\r\n\x1a\n and more of it"), 'INVALID'];
        yield 'not Base64' => ['<img>', 'INVALID'];
        yield 'an address' => ['data:image/webp;base64,' . self::webp(20), 'INVALID'];
    }

    #[DataProvider('none')]
    public function testWhatIsNone(string $picture, string $code): void
    {
        $mistakes = self::read($picture);

        self::assertInstanceOf(PlanMistakes::class, $mistakes);
        self::assertSame([['picture'], $code], [$mistakes->all[0]->path, $mistakes->all[0]->code]);
        self::assertCount(1, $mistakes->all);
    }

    private static function read(string $picture): mixed
    {
        $read = Given::from(['name' => 'The mill', 'picture' => $picture], static function (Given $sight): ArrayObject {
            $sight->line('name');

            return new ArrayObject([PlanPicture::read($sight, [])]);
        });

        return $read instanceof ArrayObject ? $read[0] : $read;
    }

    private static function webp(int $bytes): string
    {
        return base64_encode(str_pad("RIFF\0\0\0\0WEBPVP8 ", $bytes, 'x'));
    }
}
