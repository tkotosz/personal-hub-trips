<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\HubId;
use App\Domain\PickedPhotos;
use PHPUnit\Framework\TestCase;

final class PickedPhotosTest extends TestCase
{
    public function testFewerOfThemAreTheOwnersChoice(): void
    {
        $suggested = self::suggested('p1', 'p2', 'p3');

        $fewer = $suggested->fewer(['p3', 'p1', 'p1']);

        self::assertNotNull($fewer);
        self::assertTrue($fewer->isChosen());
        self::assertSame(['p1', 'p3'], self::ids($fewer), 'in the order they have');
        self::assertSame([], self::ids($suggested->fewer([]) ?? $suggested));
        self::assertNull($suggested->fewer(['p1', 'p2', 'p3']), 'none was taken away');
        self::assertNull($suggested->fewer(['p1', 'p4']), 'one was not there');
        self::assertNull(self::suggested()->fewer([]));
    }

    public function testASuggestionBecomesTheOwnersChoice(): void
    {
        $settled = self::suggested('p1')->settled();

        self::assertTrue($settled->isChosen());
        self::assertSame(['p1'], self::ids($settled));
        self::assertFalse(self::suggested()->settled()->isChosen(), 'photos may still come');
    }

    private static function suggested(string ...$ids): PickedPhotos
    {
        return PickedPhotos::suggested(array_values(array_map(HubId::fromTrusted(...), $ids)), count($ids));
    }

    /** @return list<string> */
    private static function ids(PickedPhotos $picked): array
    {
        return array_map(static fn (HubId $id): string => $id->asString(), $picked->photos);
    }
}
