<?php

/**
 * (c) Kitodo. Key to digital objects e.V. <contact@kitodo.org>
 *
 * This file is part of the Kitodo and TYPO3 projects.
 *
 * @license GNU General Public License version 3 or later.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Kitodo\Dlf\Tests\Unit\Middleware\Pdf;

use Kitodo\Dlf\Middleware\Pdf\PdfItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class PdfItemTest extends UnitTestCase
{
    #[Test]
    public function parsesItemWithEndPage(): void
    {
        $item = PdfItem::parse('record-1,3,5,,,,,90');

        self::assertSame('record-1', $item->recordId);
        self::assertSame(3, $item->startPage);
        self::assertSame(5, $item->endPage);
        self::assertSame(3, $item->getPageCount());
        self::assertNull($item->cutout);
        self::assertSame(90, $item->rotation);
    }

    #[Test]
    public function parsesItemWithoutEndPage(): void
    {
        // The basket omits the end page if it equals the start page.
        $item = PdfItem::parse('record-1,7,10.5,20,110,70.5,');

        self::assertSame(7, $item->startPage);
        self::assertSame(7, $item->endPage);
        self::assertSame([10.5, 20.0, 110.0, 70.5], $item->cutout);
        self::assertSame(0, $item->rotation);
    }

    #[Test]
    public function normalizesRotation(): void
    {
        self::assertSame(270, PdfItem::parse('record-1,1,,,,,-90')->rotation);
        self::assertSame(90, PdfItem::parse('record-1,1,,,,,450')->rotation);
    }

    #[Test]
    public function parsesSeveralItemsAndIgnoresEmptyItems(): void
    {
        $items = PdfItem::parseItems('record-1,1,,,,,0*record-2,2,4,,,,,0*');

        self::assertCount(2, $items);
        self::assertSame('record-2', $items[1]->recordId);
        self::assertSame(3, $items[1]->getPageCount());
    }

    /**
     * @return array<string, string[]>
     */
    public static function invalidItemsProvider(): array
    {
        return [
            'no items' => ['*'],
            'too few fields' => ['record-1,1,2'],
            'too many fields' => ['record-1,1,2,,,,,,0'],
            'no record ID' => [',1,,,,,0'],
            'page zero' => ['record-1,0,,,,,0'],
            'end page before start page' => ['record-1,5,4,,,,,0'],
            'page not a number' => ['record-1,a,,,,,0'],
            'incomplete cutout' => ['record-1,1,10,20,,,0'],
            'cutout not a number' => ['record-1,1,10,20,x,40,0'],
            'rotation not a number' => ['record-1,1,,,,,left'],
        ];
    }

    #[Test]
    #[DataProvider('invalidItemsProvider')]
    public function rejectsInvalidItems(string $items): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PdfItem::parseItems($items);
    }
}
