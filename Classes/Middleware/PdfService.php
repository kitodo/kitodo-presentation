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

namespace Kitodo\Dlf\Middleware;

use Kitodo\Dlf\Middleware\Pdf\PdfGenerator;
use Kitodo\Dlf\Middleware\Pdf\PdfItem;
use Kitodo\Dlf\Middleware\Pdf\PdfServiceException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Fallback PDF service for the basket plugin of the 'dlf' extension.
 *
 * Generates a PDF of pages of indexed documents, so that the basket can be used and tested without an external PDF
 * service. It is enabled per site with the site setting "dlf.pdfService.enabled" and requires the PHP extension
 * "imagick". The generated PDFs are stored in the cache "tx_dlf_pdf".
 *
 * Query parameters:
 * - `middleware` (mandatory): "dlf/pdf-service"
 * - `items` (mandatory): Items in the format of the basket plugin, see {@see PdfItem}
 * - `action` (optional): "generate" (default, show the PDF), "download" (download the PDF) or "print" (accept a
 *   simulated print job and show a confirmation page)
 * - `printer` (optional): Name of the printer shown on the confirmation page of a print job
 *
 * The basket plugin appends the items to its configured URLs, so they have to end with "items=", e.g.
 * "https://example.org/?middleware=dlf/pdf-service&action=download&items=".
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class PdfService implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @access public
     * @var string Value of the parameter "middleware"
     */
    public const MIDDLEWARE = 'dlf/pdf-service';

    /**
     * @access public
     * @var string Identifier of the cache of the generated PDFs
     */
    public const CACHE = 'tx_dlf_pdf';

    /**
     * The process method of the middleware.
     *
     * @access public
     *
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     *
     * @return ResponseInterface The PDF, a confirmation page of a print job or an error message
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parameters = $request->getQueryParams();
        if (($parameters['middleware'] ?? '') !== self::MIDDLEWARE) {
            return $handler->handle($request);
        }

        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $this->errorResponse('Only GET requests are allowed', 405)->withHeader('Allow', 'GET, HEAD');
        }

        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !$site->getSettings()->get('dlf.pdfService.enabled', false)) {
            return $this->errorResponse('The PDF service is not enabled for this site', 404);
        }
        if (!PdfGenerator::isAvailable()) {
            $this->logger?->error('The PDF service requires the PHP extension "imagick"');
            return $this->errorResponse('The PDF service requires the PHP extension "imagick"', 501);
        }

        $action = (string) ($parameters['action'] ?? 'generate');
        if (!in_array($action, ['generate', 'download', 'print'], true)) {
            return $this->errorResponse('Unknown action "' . $action . '"', 400);
        }

        try {
            $items = PdfItem::parseItems((string) ($parameters['items'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse('Invalid parameter "items": ' . $e->getMessage(), 400);
        }

        $settings = $site->getSettings();
        $generator = GeneralUtility::makeInstance(
            PdfGenerator::class,
            (int) $settings->get('plugin.tx_dlf.persistence.storagePid', 0),
            (int) $settings->get('dlf.pdfService.maxPages', 50),
            (int) $settings->get('dlf.pdfService.resolution', 150)
        );

        try {
            $pdf = $this->getPdf($generator, $items, $site);
        } catch (PdfServiceException $e) {
            if ($e->getStatusCode() >= 500) {
                $this->logger?->error($e->getMessage());
            }
            return $this->errorResponse($e->getMessage(), $e->getStatusCode());
        }

        if ($action === 'print') {
            return $this->printResponse($items, (string) ($parameters['printer'] ?? ''));
        }
        return $this->pdfResponse($pdf, $items, $action === 'download');
    }

    /**
     * Get the PDF from the cache or generate it.
     *
     * @access protected
     *
     * @param PdfGenerator $generator
     * @param PdfItem[] $items
     * @param Site $site
     *
     * @return string
     *
     * @throws PdfServiceException if the PDF cannot be generated
     */
    protected function getPdf(PdfGenerator $generator, array $items, Site $site): string
    {
        $cache = $this->getCache();
        $identifier = sha1(implode('*', array_map(fn (PdfItem $item) => $item->toString(), $items)) . '|' . serialize([
            $site->getIdentifier(),
            $site->getSettings()->get('plugin.tx_dlf.persistence.storagePid', 0),
            $site->getSettings()->get('dlf.pdfService.resolution', 150),
        ]));
        $pdf = $cache->get($identifier);
        if (!is_string($pdf)) {
            $pdf = $generator->generate($items);
            $cache->set($identifier, $pdf);
        }
        return $pdf;
    }

    /**
     * Get the cache of the generated PDFs.
     *
     * @access protected
     *
     * @return FrontendInterface
     */
    protected function getCache(): FrontendInterface
    {
        return GeneralUtility::makeInstance(CacheManager::class)->getCache(self::CACHE);
    }

    /**
     * Create the response containing the PDF.
     *
     * @access protected
     *
     * @param string $pdf
     * @param PdfItem[] $items
     * @param bool $download Whether the browser should download the PDF instead of showing it
     *
     * @return ResponseInterface
     */
    protected function pdfResponse(string $pdf, array $items, bool $download): ResponseInterface
    {
        $firstItem = $items[0];
        $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $firstItem->recordId) . '_' . $firstItem->startPage
            . ($firstItem->endPage !== $firstItem->startPage ? '-' . $firstItem->endPage : '')
            . (count($items) > 1 ? '_and_more' : '') . '.pdf';
        $response = new Response('php://temp', 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($pdf),
            'Content-Disposition' => ($download ? 'attachment' : 'inline') . '; filename="' . $fileName . '"',
        ]);
        $response->getBody()->write($pdf);
        return $response;
    }

    /**
     * Accept a simulated print job: log it and create a confirmation page.
     *
     * @access protected
     *
     * @param PdfItem[] $items
     * @param string $printer Name of the printer
     *
     * @return ResponseInterface
     */
    protected function printResponse(array $items, string $printer): ResponseInterface
    {
        $pageCount = array_sum(array_map(fn (PdfItem $item) => $item->getPageCount(), $items));
        $itemList = implode(' * ', array_map(fn (PdfItem $item) => $item->toString(), $items));
        $this->logger?->notice('Simulated print job with ' . $pageCount . ' pages for printer "' . $printer . '": ' . $itemList);

        return new HtmlResponse(
            '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Print job accepted</title></head><body>'
            . '<h1>Print job accepted</h1>'
            . '<p>The PDF service simulates printing: the PDF was generated, but not sent to a printer.</p>'
            . '<dl><dt>Printer</dt><dd class="printer">' . htmlspecialchars($printer !== '' ? $printer : 'default') . '</dd>'
            . '<dt>Pages</dt><dd class="pages">' . $pageCount . '</dd>'
            . '<dt>Items</dt><dd class="items">' . htmlspecialchars($itemList) . '</dd></dl>'
            . '</body></html>'
        );
    }

    /**
     * Create a plain text error response.
     *
     * @access protected
     *
     * @param string $message
     * @param int $statusCode
     *
     * @return ResponseInterface
     */
    protected function errorResponse(string $message, int $statusCode): ResponseInterface
    {
        $response = new Response('php://temp', $statusCode, ['Content-Type' => 'text/plain; charset=utf-8']);
        $response->getBody()->write($message . "\n");
        return $response;
    }
}
