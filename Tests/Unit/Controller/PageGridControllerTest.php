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
use ReflectionClass;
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
        // Only the access to the parsed document is replaced, so that the
        // accessors of the physical structure are tested as well. The first
        // node of the physical structure is the physical sequence, which is
        // followed by the pages.
        // The abstract methods have to be replaced as well.
        $abstractMethods = array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(AbstractDocument::class))->getMethods(ReflectionMethod::IS_ABSTRACT)
        );
        $currentDocument = $this->getMockBuilder(AbstractDocument::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array_values(array_unique([...$abstractMethods, 'getPhysicalStructure', 'getFileLocation'])))
            ->getMock();
        $currentDocument->method('getPhysicalStructure')->willReturn([
            'PHYS_0000' => ['id' => 'PHYS_0000', 'orderlabel' => ''],
            'PHYS_0001' => ['id' => 'PHYS_0001'] + $physicalStructureInfo,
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
