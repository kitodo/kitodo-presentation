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

namespace Kitodo\Dlf\Tests\Functional\Controller;

use Kitodo\Dlf\Controller\ToolboxController;
use PHPUnit\Framework\Attributes\Test;

/**
 * This test class hard-codes the URL that is used to load the METS of document 2002 (see documents_local.csv).
 * It will fail unless the docker test environment is used with the proxy hosted at "web:8001".
 */
class ToolboxControllerTest extends AbstractControllerTestCase
{
    private static array $databaseFixtures = [
        __DIR__ . '/../../Fixtures/Controller/documents_local.csv',
        __DIR__ . '/../../Fixtures/Controller/pages.csv',
        __DIR__ . '/../../Fixtures/Controller/solrcores.csv'
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpData(self::$databaseFixtures);
    }

    #[Test]
    public function canFulltextDownloadTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'fulltextDownloadTool'
        ];
        $templateHtml = '<html>fulltextDownload:{fulltextDownload}</html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'page' => 2 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>fulltextDownload:1</html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canFulltextTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'fulltextTool',
            'activateFullTextInitially' => 1
        ];
        $templateHtml = '<html>fulltext:{fulltext},activateFullTextInitially:{activateFullTextInitially}</html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'page' => 2 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>fulltext:1,activateFullTextInitially:1</html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canImageDownloadTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'imageDownloadTool'
        ];
        $templateHtml = '<html>imageDownload:<f:for each="{imageDownload}" as="image">
            {image.url}{image.mimetypeLabel}</f:for>
        </html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'double' => 1, 'page' => 1 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>imageDownload:
            http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/00000001.tif.large.jpg (JPG)
            http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/00000002.tif.large.jpg (JPG)
        </html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canImageManipulationTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'imageManipulationTool',
            'parentContainer' => '.parent-container'
        ];
        $templateHtml = '<html>imageManipulation:{imageManipulation},parentContainer:{parentContainer}</html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'page' => 2 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>imageManipulation:1,parentContainer:.parent-container</html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canMainAction()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'solrcore' => self::$solrCoreId,
            'library' => 1,
            'tools' => 'annotationTool',
            'limit' => 1
        ];
        $templateHtml = '<html>double:{double}</html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 1001, 'double' => 1 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>double:1</html>';
        $this->assertEquals($expected, $actual);

    }

    #[Test]
    public function canFileDownloadTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'fileDownloadTool'
        ];
        $templateHtml = '<html>pageLink:<f:for each="{pageLink}" as="link">
            {link.url}</f:for>
            workLink:{workLink.url}
        </html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'double' => 1, 'page' => 1 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>pageLink:
            http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/00000001.tif.pdf
            http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/00000002.tif.pdf
            workLink:http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/full.pdf
        </html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canFileDownloadToolWithFormerName()
    {
        // The tool was called "pdfDownloadTool" before it was renamed.
        $settings = [
            'storagePid' => self::$storagePid,
            'tools' => 'pdfDownloadTool'
        ];
        $templateHtml = '<html>tools:<f:for each="{tools}" key="tool" as="enabled">{tool}</f:for>
            workLink:{workLink.url}
        </html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'double' => 1, 'page' => 1 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>tools:fileDownloadTool
            workLink:http://web:8001/Tests/Fixtures/Controller/mets_local/jpegs/full.pdf
        </html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canSearchInDocumentTool()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'solrcore' => self::$solrCoreId,
            'tools' => 'searchInDocumentTool',
            'queryInputName' => 'queryInputName',
            'startInputName' => 'startInputName',
            'idInputName' => 'idInputName',
            'pageInputName' => 'pageInputName',
            'highlightWordInputName' => 'highlightWordInputName',
            'encryptedInputName' => 'encryptedInputName',
            'documentIdUrlSchema' => 'https://host.de/items/*id*/record',
        ];
        $templateHtml = '<html>
            LABEL_QUERY_URL:{searchInDocument.labelQueryUrl}
            LABEL_START:{searchInDocument.labelStart}
            LABEL_ID:{searchInDocument.labelId}
            LABEL_PAGE_URL:{searchInDocument.labelPageUrl}
            LABEL_HIGHLIGHT_WORD:{searchInDocument.labelHighlightWord}
            LABEL_ENCRYPTED:{searchInDocument.labelEncrypted}
            CURRENT_DOCUMENT:{searchInDocument.documentId}
        </html>';
        $controller = $this->setUpController(ToolboxController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', ['tx_dlf' => [ 'id' => 2002, 'page' => 1 ] ]);

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>
            LABEL_QUERY_URL:queryInputName
            LABEL_START:startInputName
            LABEL_ID:idInputName
            LABEL_PAGE_URL:pageInputName
            LABEL_HIGHLIGHT_WORD:highlightWordInputName
            LABEL_ENCRYPTED:encryptedInputName
            CURRENT_DOCUMENT:2002
        </html>';
        $this->assertEquals($expected, $actual);
    }
}
