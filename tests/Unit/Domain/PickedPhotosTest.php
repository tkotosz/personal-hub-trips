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

    public function testWhatTheOwnerSawOfASuggestionIsTheirChoice(): void
    {
        $seen = self::suggested('p1', 'p2', 'p3')->seen(['p3', 'p9', 'p1']);

        self::assertTrue($seen->isChosen());
        self::assertSame(['p1', 'p3'], self::ids($seen), 'in the order they have');
        $none = self::suggested('p1')->seen(['p2']);
        self::assertFalse($none->isChosen());
        self::assertSame(['p1'], self::ids($none));
        self::assertFalse(self::suggested()->seen(['p1'])->isChosen(), 'photos may still come');
        self::assertSame(['p1', 'p3'], self::ids($seen->seen(['p1'])), 'they chose before');
    }

    public function testOthersAreSuggestedWhenMorePhotosCameUnlessTheOwnerIsAboutToChoose(): void
    {
        $suggested = self::suggested('p1', 'p2');

        self::assertTrue(PickedPhotos::areDue($suggested, 3));
        self::assertTrue(PickedPhotos::areDue($suggested, 3, ['p9']), 'they see none of these');
        self::assertFalse(PickedPhotos::areDue($suggested, 3, ['p2']));
        self::assertFalse(PickedPhotos::areDue($suggested, 2));
        self::assertTrue(PickedPhotos::areDue(null, 1, ['p1']), 'none were suggested yet');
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
