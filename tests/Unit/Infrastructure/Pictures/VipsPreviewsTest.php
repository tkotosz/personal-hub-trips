<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Pictures;

use App\Domain\PreviewMaker;
use App\Infrastructure\Pictures\VipsPreviews;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Safe\exec;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\getimagesizefromstring;
use function Safe\glob;
use function Safe\unlink;

/** Pictures drawn here, cut with the real vips. */
final class VipsPreviewsTest extends TestCase
{
    /** A dark circle in the middle of a light picture. */
    private const string CIRCLE = '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d">'
        . '<rect width="100%%" height="100%%" fill="#ddd"/><circle cx="50%%" cy="50%%" r="%3$d" fill="#111"/></svg>';

    protected function tearDown(): void
    {
        self::assertSame([], glob(sys_get_temp_dir() . '/preview-*'), 'nothing is left behind');
    }

    /** @return iterable<string, array{int, int}> */
    public static function shapes(): iterable
    {
        yield 'lying' => [1600, 1200];
        yield 'standing' => [1200, 1600];
        yield 'very wide' => [1600, 500];
        yield 'small' => [300, 400];
    }

    #[DataProvider('shapes')]
    public function testTheMiddleOfItNotStretched(int $width, int $height): void
    {
        $radius = intdiv(min($width, $height), 5);

        $jpeg = new VipsPreviews()->make(self::drawn(sprintf(self::CIRCLE, $width, $height, $radius)));

        self::assertNotNull($jpeg);
        $size = getimagesizefromstring($jpeg);
        self::assertSame([1200, 630, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
        // the circle is still one: as wide as it is high, in the middle
        $scale = max(1200 / $width, 630 / $height);
        [$left, $top, $wide, $high] = self::darkPart($jpeg);
        self::assertEqualsWithDelta(2 * $radius * $scale, $wide, 6);
        self::assertEqualsWithDelta(2 * $radius * $scale, $high, 6);
        self::assertEqualsWithDelta(600, $left + $wide / 2, 4);
        self::assertEqualsWithDelta(315, $top + $high / 2, 4);
    }

    public function testItIsNeverTooLarge(): void
    {
        // noise is what takes the most
        $file = self::temporary();
        self::vips("gaussnoise $file.v 1600 1200 --mean 128 --sigma 60 && vips cast $file.v $file.webp uchar");
        $noise = file_get_contents("$file.webp");
        array_map(unlink(...), ["$file.v", "$file.webp"]);

        $jpeg = new VipsPreviews()->make($noise);

        self::assertNotNull($jpeg);
        self::assertLessThan(PreviewMaker::MOST, strlen($jpeg));
        self::assertGreaterThan(100_000, strlen($jpeg), 'no worse than it has to be');
    }

    public function testItSaysNothingOfTheCamera(): void
    {
        $file = self::temporary();
        self::vips("black $file.jpg 1600 1200");
        $jpeg = file_get_contents("$file.jpg");
        unlink("$file.jpg");
        // EXIF goes right after the first two bytes: one field, the camera's model
        $camera = "Lantern Camera\0";
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x0110, 2, strlen($camera), 26) . pack('V', 0);
        $exif = "Exif\0\0$tiff$camera";

        $made = new VipsPreviews()->make(
            substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2),
        );

        self::assertNotNull($made);
        self::assertStringNotContainsString('Lantern', $made);
        self::assertStringNotContainsString('Exif', $made);
    }

    public function testNoPicture(): void
    {
        self::assertNull(new VipsPreviews()->make('no picture'));
        self::assertNull(new VipsPreviews()->make(''));
    }

    /** @return string as WebP, as the large pictures are */
    private static function drawn(string $svg): string
    {
        $file = self::temporary();
        file_put_contents("$file.svg", $svg);
        self::vips("copy $file.svg $file.webp");
        $webp = file_get_contents("$file.webp");
        array_map(unlink(...), ["$file.svg", "$file.webp"]);

        return $webp;
    }

    /** @return array{int, int, int, int} its left, top, width and height */
    private static function darkPart(string $jpeg): array
    {
        $file = self::temporary();
        file_put_contents("$file.jpg", $jpeg);
        $found = self::vips("find_trim $file.jpg --background 221 --threshold 100");
        unlink("$file.jpg");
        self::assertCount(4, $found);

        return [(int) $found[0], (int) $found[1], (int) $found[2], (int) $found[3]];
    }

    private static function temporary(): string
    {
        return sys_get_temp_dir() . '/drawn-' . bin2hex(random_bytes(4));
    }

    /** @return list<string> what it said */
    private static function vips(string $command): array
    {
        exec("vips $command", $said, $exit);
        self::assertSame(0, $exit);

        return array_values(array_filter($said ?? [], is_string(...)));
    }
}
