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
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests that request parameters are safely inserted into the viewer HTML.
 */
class Embedded3dViewerTest extends UnitTestCase
{
    /**
     * @var Embedded3dViewer
     */
    protected $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new Embedded3dViewer();
    }

    /**
     * @test
     */
    public function replacePlaceholdersEscapesModelUrl(): void
    {
        $template = '<model-viewer src="{{modelUrl}}" data-path="{{modelPath}}" data-file=\'{{modelResource}}\'></model-viewer>';
        $model = 'https://example.com/a.glb"><script>alert(1)</script>';

        $html = $this->middleware->replacePlaceholders('fileadmin/dlf_3d_viewers/v/', $template, $model, pathinfo($model));

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('src="https://example.com/a.glb&quot;&gt;&lt;script&gt;', $html);
    }

    public function modelUrlProvider(): array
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

    /**
     * @test
     * @dataProvider modelUrlProvider
     */
    public function isValidModelUrlAcceptsOnlyHttpOrRelativeUrls(string $model, bool $expected): void
    {
        $method = new \ReflectionMethod(Embedded3dViewer::class, 'isValidModelUrl');
        $method->setAccessible(true);
        self::assertSame($expected, $method->invoke($this->middleware, $model));
    }
}
