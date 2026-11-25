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

namespace Kitodo\Dlf\Tests\Functional\Api;

use Kitodo\Dlf\Middleware\PdfService;
use Kitodo\Dlf\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PdfServiceTest extends FunctionalTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('imagick')) {
            self::markTestSkipped('The PDF service requires the PHP extension "imagick"');
        }

        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/PdfService/documents.csv');
        GeneralUtility::makeInstance(CacheManager::class)->getCache(PdfService::CACHE)->flush();
    }

    /**
     * Send a request with the given query parameters to the PDF service.
     *
     * @access protected
     *
     * @param array<string, string> $query The query parameters without "middleware"
     * @param array<string, mixed> $settings Site settings
     * @param string $method HTTP method
     *
     * @return ResponseInterface
     */
    protected function queryPdfService(array $query, array $settings = [], string $method = 'GET'): ResponseInterface
    {
        $settings = array_replace_recursive([
            'plugin' => ['tx_dlf' => ['persistence' => ['storagePid' => 20000]]],
            'dlf' => ['pdfService' => ['enabled' => true, 'maxPages' => 3, 'resolution' => 150]],
        ], $settings);
        $site = new Site('dlf-testing', 1, ['base' => 'http://localhost/'], SiteSettings::createFromSettingsTree($settings));

        $query = array_merge(['middleware' => PdfService::MIDDLEWARE], $query);
        $request = (new ServerRequest('http://localhost/?' . http_build_query($query), $method))
            ->withQueryParams($query)
            ->withAttribute('site', $site);

        // The handler is only called if the middleware does not handle the request.
        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withStatus(418);
            }
        };

        return GeneralUtility::makeInstance(PdfService::class)->process($request, $handler);
    }

    /**
     * Get the sizes (width and height in points) of the pages of a PDF.
     *
     * @access protected
     *
     * @param string $pdf
     *
     * @return float[][]
     */
    protected function getPageSizes(string $pdf): array
    {
        preg_match_all('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $matches, PREG_SET_ORDER);
        return array_map(fn (array $match) => [(float) $match[1], (float) $match[2]], $matches);
    }

    #[Test]
    public function passesOtherRequestsOn(): void
    {
        $response = $this->queryPdfService(['middleware' => 'dlf/other']);

        self::assertSame(418, $response->getStatusCode());
    }

    #[Test]
    public function rejectsRequestsIfNotEnabled(): void
    {
        $response = $this->queryPdfService(['items' => 'pdf-service-test,1,,,,,0'], ['dlf' => ['pdfService' => ['enabled' => false]]]);

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('not enabled', (string) $response->getBody());
    }

    #[Test]
    public function rejectsPostRequests(): void
    {
        $response = $this->queryPdfService(['items' => 'pdf-service-test,1,,,,,0'], [], 'POST');

        self::assertSame(405, $response->getStatusCode());
    }

    #[Test]
    public function rejectsInvalidRequests(): void
    {
        self::assertSame(400, $this->queryPdfService(['items' => 'pdf-service-test,1'])->getStatusCode());
        self::assertSame(400, $this->queryPdfService(['items' => 'pdf-service-test,1,,,,,0', 'action' => 'delete'])->getStatusCode());
    }

    #[Test]
    public function rejectsTooManyPages(): void
    {
        $response = $this->queryPdfService(['items' => 'pdf-service-test,1,2,,,,,0*pdf-service-test,1,2,,,,,0']);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('at most 3 pages', (string) $response->getBody());
    }

    #[Test]
    public function returnsErrorsForMissingDocumentsAndPages(): void
    {
        self::assertSame(404, $this->queryPdfService(['items' => 'unknown,1,,,,,0'])->getStatusCode());
        self::assertSame(404, $this->queryPdfService(['items' => 'pdf-service-test,3,,,,,0'])->getStatusCode());
        // The document is not in the storage folder of the site.
        self::assertSame(404, $this->queryPdfService(['items' => 'pdf-service-test,1,,,,,0'], ['plugin' => ['tx_dlf' => ['persistence' => ['storagePid' => 1]]]])->getStatusCode());
        // The document cannot be loaded from its location.
        self::assertSame(502, $this->queryPdfService(['items' => 'pdf-service-missing,1,,,,,0'])->getStatusCode());
    }

    #[Test]
    public function rejectsCutoutOutsideOfPage(): void
    {
        $response = $this->queryPdfService(['items' => 'pdf-service-test,2,400,300,500,400,0']);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('outside of page 2', (string) $response->getBody());
    }

    #[Test]
    public function generatesPdfOfSvgAndRasterImages(): void
    {
        $response = $this->queryPdfService(['items' => 'pdf-service-test,1,2,,,,,0']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertSame('inline; filename="pdf-service-test_1-2.pdf"', $response->getHeaderLine('Content-Disposition'));
        $pdf = (string) $response->getBody();
        self::assertStringStartsWith('%PDF', $pdf);
        // The SVG page (192 x 96 units of 1/96 inch) keeps its size, the PNG page (300 x 200 pixels) has 150 DPI.
        $pageSizes = $this->getPageSizes($pdf);
        self::assertCount(2, $pageSizes);
        self::assertEqualsWithDelta([144, 72], $pageSizes[0], 1);
        self::assertEqualsWithDelta([144, 96], $pageSizes[1], 1);
    }

    #[Test]
    public function generatesPdfWithCutoutAndRotation(): void
    {
        $response = $this->queryPdfService([
            'action' => 'download',
            'items' => 'pdf-service-test,1,0,0,96,48,0*pdf-service-test,2,10,20,110,70,90*',
        ]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('attachment; filename="pdf-service-test_1_and_more.pdf"', $response->getHeaderLine('Content-Disposition'));
        $pageSizes = $this->getPageSizes((string) $response->getBody());
        self::assertCount(2, $pageSizes);
        // The cutout of the SVG page is given in its units, i.e. it is half of the page.
        self::assertEqualsWithDelta([72, 36], $pageSizes[0], 1);
        // The cutout of the PNG page has 100 x 50 pixels and is rotated.
        self::assertEqualsWithDelta([24, 48], $pageSizes[1], 1);
    }

    #[Test]
    public function acceptsPrintJobs(): void
    {
        $response = $this->queryPdfService(['action' => 'print', 'printer' => 'Reading <room>', 'items' => 'pdf-service-test,1,2,,,,,0']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = (string) $response->getBody();
        self::assertStringContainsString('Print job accepted', $body);
        self::assertStringContainsString('<dd class="printer">Reading &lt;room&gt;</dd>', $body);
        self::assertStringContainsString('<dd class="pages">2</dd>', $body);
    }

    #[Test]
    public function servesCachedPdf(): void
    {
        $query = ['items' => 'pdf-service-test,1,,,,,0'];
        $pdf = (string) $this->queryPdfService($query)->getBody();

        // The document is not needed anymore once the PDF is cached.
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_dlf_documents')
            ->delete('tx_dlf_documents', ['record_id' => 'pdf-service-test']);
        $response = $this->queryPdfService(array_merge($query, ['action' => 'download']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($pdf, (string) $response->getBody());
    }
}
