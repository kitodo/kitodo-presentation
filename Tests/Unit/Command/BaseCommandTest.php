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

namespace Kitodo\Dlf\Tests\Unit\Command;

use Kitodo\Dlf\Command\BaseCommand;
use Kitodo\Dlf\Domain\Model\Library;
use Kitodo\Dlf\Domain\Repository\CollectionRepository;
use Kitodo\Dlf\Domain\Repository\DocumentRepository;
use Kitodo\Dlf\Domain\Repository\LibraryRepository;
use Kitodo\Dlf\Domain\Repository\SolrCoreRepository;
use Kitodo\Dlf\Domain\Repository\StructureRepository;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionProperty;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class BaseCommandTest extends UnitTestCase
{
    #[Test]
    public function resolvesMetadataOwnerForEachDocument(): void
    {
        $firstOwner = $this->createLibrary('first');
        $secondOwner = $this->createLibrary('second');
        $command = $this->createCommand([
            'first' => $firstOwner,
            'second' => $secondOwner,
        ]);

        $this->invoke($command, 'setNewOwner', 'first');
        self::assertSame($firstOwner, $this->getOwner($command));

        $this->invoke($command, 'setNewOwner', 'second');
        self::assertSame($secondOwner, $this->getOwner($command));
    }

    #[Test]
    public function explicitOwnerOverridesMetadataForEveryDocument(): void
    {
        $explicitOwner = $this->createLibrary('explicit');
        $metadataOwner = $this->createLibrary('metadata');
        $command = $this->createCommand([
            'explicit' => $explicitOwner,
            'metadata' => $metadataOwner,
        ]);

        $this->invoke($command, 'setOwner', 'explicit');
        $this->invoke($command, 'setNewOwner', 'metadata');

        self::assertSame($explicitOwner, $this->getOwner($command));
    }

    /**
     * @param array<string, Library> $libraries
     */
    private function createCommand(array $libraries): BaseCommand
    {
        $libraryRepository = $this->createMock(LibraryRepository::class);
        $libraryRepository->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?Library => $libraries[$criteria['indexName']] ?? null
        );

        return new BaseCommand(
            $this->createMock(CollectionRepository::class),
            $this->createMock(DocumentRepository::class),
            $libraryRepository,
            $this->createMock(SolrCoreRepository::class),
            $this->createMock(StructureRepository::class)
        );
    }

    private function createLibrary(string $indexName): Library
    {
        $library = new Library();
        $library->setIndexName($indexName);
        return $library;
    }

    private function invoke(BaseCommand $command, string $methodName, string $owner): void
    {
        (new ReflectionMethod(BaseCommand::class, $methodName))->invoke($command, $owner);
    }

    private function getOwner(BaseCommand $command): ?Library
    {
        return (new ReflectionProperty(BaseCommand::class, 'owner'))->getValue($command);
    }
}
