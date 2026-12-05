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
use Kitodo\Dlf\Controller\Embedded3dViewerController;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use TYPO3Fluid\Fluid\View\ViewInterface;

class Embedded3dViewerControllerTest extends UnitTestCase
{
    private const DOCUMENT_URL = 'https://example.org/mets.xml';

    #[Test]
    public function mainActionLoadsConfiguredDocumentAsTrustedLocation(): void
    {
        $controller = $this->createController();

        $controller->mainAction();

        self::assertSame([[self::DOCUMENT_URL, true]], $controller->requestedDocuments);
    }

    #[Test]
    public function mainActionRendersViewIfConfiguredDocumentCannotBeLoaded(): void
    {
        $controller = $this->createController();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains(self::DOCUMENT_URL));
        (new ReflectionProperty(AbstractController::class, 'logger'))->setValue($controller, $logger);

        $response = $controller->mainAction();

        self::assertSame('rendered view', (string) $response->getBody());
    }

    /**
     * Create a controller that is configured with a document which cannot
     * be loaded, and that records the requested documents.
     *
     * @return Embedded3dViewerController&object{requestedDocuments: array<int, array{string, bool}>}
     */
    private function createController(): Embedded3dViewerController
    {
        $controller = new class () extends Embedded3dViewerController {
            /**
             * @var array<int, array{string, bool}>
             */
            public array $requestedDocuments = [];

            protected function getDocumentByUrl(string $documentUrl, bool $isTrustedLocation = false): ?AbstractDocument
            {
                $this->requestedDocuments[] = [$documentUrl, $isTrustedLocation];
                return null;
            }
        };

        $view = $this->createMock(ViewInterface::class);
        $view->method('render')->willReturn('rendered view');
        $request = $this->createMock(RequestInterface::class);
        $request->method('getAttribute')->willReturnMap([
            ['language', null, $this->createMock(SiteLanguage::class)],
        ]);

        $controller->injectResponseFactory(new ResponseFactory());
        $controller->injectStreamFactory(new StreamFactory());
        $this->setProperty($controller, ActionController::class, 'view', $view);
        $this->setProperty($controller, ActionController::class, 'request', $request);
        $this->setProperty($controller, ActionController::class, 'settings', ['document' => self::DOCUMENT_URL]);
        $this->setProperty($controller, AbstractController::class, 'requestData', []);
        $this->setProperty($controller, AbstractController::class, 'logger', $this->createMock(LoggerInterface::class));

        return $controller;
    }

    /**
     * Set a protected property of the given controller.
     *
     * @param object $object The controller
     * @param class-string $class The class that declares the property
     * @param string $name The name of the property
     * @param mixed $value The value to set
     */
    private function setProperty(object $object, string $class, string $name, mixed $value): void
    {
        (new ReflectionProperty($class, $name))->setValue($object, $value);
    }
}
