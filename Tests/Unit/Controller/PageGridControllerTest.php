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

namespace Kitodo\Dlf\Tests\Unit\Controller;

use Kitodo\Dlf\Common\AbstractDocument;
use Kitodo\Dlf\Controller\AbstractController;
use Kitodo\Dlf\Controller\PageGridController;
use Kitodo\Dlf\Domain\Model\Document;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionProperty;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class PageGridControllerTest extends UnitTestCase
{
    #[Test]
    public function getEntryReturnsThumbnailOfFirstMatchingFileGroup(): void
    {
        $entry = $this->getEntry(
            ['orderlabel' => '1', 'files' => ['THUMBS' => 'FILE_0001_THUMBS', 'DEFAULT' => 'FILE_0001_DEFAULT']],
            ['PREVIEW', 'THUMBS']
        );

        self::assertSame(
            ['pagination' => '1', 'page' => 1, 'thumbnail' => 'https://example.org/FILE_0001_THUMBS'],
            $entry
        );
    }

    #[Test]
    public function getEntryReturnsEmptyThumbnailForPageWithoutFiles(): void
    {
        // A page without a file in any of the configured file groups has no
        // "files" entry in its physical structure information.
        $entry = $this->getEntry(['orderlabel' => '1'], ['THUMBS']);

        self::assertSame(['pagination' => '1', 'page' => 1, 'thumbnail' => ''], $entry);
    }

    /**
     * Call PageGridController::getEntry() for the first page of a document
     * with the given physical structure information.
     *
     * @param mixed[] $physicalStructureInfo The information of the first page
     * @param string[] $fileGrpThumbs The file groups of thumbnails
     *
     * @return array<string,string|int> The entry of the first page
     */
    private function getEntry(array $physicalStructureInfo, array $fileGrpThumbs): array
    {
        $currentDocument = $this->createMock(AbstractDocument::class);
        $currentDocument->method('__get')->willReturnMap([
            ['physicalStructure', [1 => 'PHYS_0001']],
            ['physicalStructureInfo', ['PHYS_0001' => $physicalStructureInfo]],
        ]);
        $currentDocument->method('getFileLocation')->willReturnCallback(
            static fn (string $fileId): string => 'https://example.org/' . $fileId
        );

        $document = new Document();
        $document->setCurrentDocument($currentDocument);

        $controller = new PageGridController();
        $property = new ReflectionProperty(AbstractController::class, 'document');
        $property->setValue($controller, $document);

        $method = new ReflectionMethod(PageGridController::class, 'getEntry');
        return $method->invoke($controller, 1, $fileGrpThumbs);
    }
}
