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

namespace Kitodo\Dlf\Tests\Unit\Middleware;

use Kitodo\Dlf\Middleware\Embedded3dViewer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests that request parameters are safely inserted into the viewer HTML.
 */
class Embedded3dViewerTest extends UnitTestCase
{
    protected Embedded3dViewer $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new Embedded3dViewer();
    }

    #[Test]
    public function replacePlaceholdersEscapesModelUrlAndViewerParams(): void
    {
        $template = '<model-viewer src="{{modelUrl}}" data-path="{{modelPath}}" data-file=\'{{modelResource}}\'></model-viewer><p>{{viewerParam.x}}</p>';
        $model = 'https://example.com/a.glb"><script>alert(1)</script>';
        $parameters = [
            'model' => $model,
            'viewerParam' => ['x' => '<img src=x onerror=alert(1)>'],
        ];

        $html = $this->middleware->replacePlaceholders('fileadmin/dlf_3d_viewers/v/', $template, $parameters, pathinfo($model));

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('src="https://example.com/a.glb&quot;&gt;&lt;script&gt;', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    #[Test]
    public function replacePlaceholdersIgnoresNonScalarViewerParams(): void
    {
        $parameters = [
            'model' => 'https://example.com/a.glb',
            'viewerParam' => ['x' => ['nested']],
        ];

        $html = $this->middleware->replacePlaceholders('', '{{viewerParam.x}}', $parameters, pathinfo($parameters['model']));

        self::assertSame('{{viewerParam.x}}', $html);
    }

    #[Test]
    public function viewerBaseUrlUsesPublicFolderUrlAndAddsTrailingSlash(): void
    {
        $viewerFolder = $this->createMock(Folder::class);
        $viewerFolder->expects(self::once())
            ->method('getPublicUrl')
            ->willReturn('/fileadmin/dlf_3d_viewers/dlf-aim-3d');
        $method = new ReflectionMethod(Embedded3dViewer::class, 'getViewerBaseUrl');

        self::assertSame('/fileadmin/dlf_3d_viewers/dlf-aim-3d/', $method->invoke($this->middleware, $viewerFolder));
    }

    #[Test]
    public function viewerBaseUrlReturnsNullWhenFolderHasNoPublicUrl(): void
    {
        $viewerFolder = $this->createMock(Folder::class);
        $viewerFolder->expects(self::once())
            ->method('getPublicUrl')
            ->willReturn(null);
        $method = new ReflectionMethod(Embedded3dViewer::class, 'getViewerBaseUrl');

        self::assertNull($method->invoke($this->middleware, $viewerFolder));
    }

    public static function modelUrlProvider(): array
    {
        return [
            'https url' => ['https://example.com/models/a.glb?x=1&y=2', true],
            'http url' => ['http://example.com/a.gltf', true],
            'protocol-relative url' => ['//example.com/a.glb', true],
            'absolute path' => ['/fileadmin/models/a.glb', true],
            'relative path' => ['fileadmin/models/a.glb', true],
            'javascript scheme' => ['javascript:alert(1)', false],
            'javascript scheme mixed case' => ['JaVaScRiPt:alert(1)', false],
            'javascript scheme with whitespace' => ["java\tscript:alert(1)", false],
            'leading whitespace' => [' javascript:alert(1)', false],
            'data scheme' => ['data:text/html,<script>alert(1)</script>', false],
            'ftp scheme' => ['ftp://example.com/a.glb', false],
            'http without host' => ['http:/a.glb', false],
        ];
    }

    #[Test]
    #[DataProvider('modelUrlProvider')]
    public function isValidModelUrlAcceptsOnlyHttpOrRelativeUrls(string $model, bool $expected): void
    {
        $method = new ReflectionMethod(Embedded3dViewer::class, 'isValidModelUrl');
        self::assertSame($expected, $method->invoke($this->middleware, $model));
    }
}
