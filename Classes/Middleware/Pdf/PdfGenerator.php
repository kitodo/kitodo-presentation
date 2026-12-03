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

namespace Kitodo\Dlf\Middleware\Pdf;

use Kitodo\Dlf\Common\AbstractDocument;
use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Configuration\UseGroupsConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Generates a PDF of pages of indexed documents with ImageMagick (PHP extension "imagick").
 *
 * The page images are taken from the file groups configured as "useGroupsDownloadImage" in the extension
 * configuration. Vector images (SVG) are rendered with the given resolution. Cutouts are given in pixels of the page
 * image with the origin top left; for vector images, in the units of the image (e.g. the SVG "viewBox").
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class PdfGenerator
{
    /**
     * @access protected
     * @var int Maximum memory used by ImageMagick in bytes
     */
    protected const MEMORY_LIMIT = 256 * 1024 * 1024;

    /**
     * @access protected
     * @var int Maximum disk space used by ImageMagick for its pixel cache in bytes
     */
    protected const DISK_LIMIT = 1024 * 1024 * 1024;

    /**
     * @access protected
     * @var int Maximum width and height of a page image in pixels
     */
    protected const SIZE_LIMIT = 20000;

    /**
     * @access protected
     * @var int Maximum time for generating a PDF in seconds
     */
    protected const TIME_LIMIT = 120;

    /**
     * @access protected
     * @var int JPEG quality of the pages in the PDF
     */
    protected const JPEG_QUALITY = 85;

    /**
     * @access protected
     * @var array<string, AbstractDocument> Documents loaded for the current request indexed by record ID
     */
    protected array $documents = [];

    /**
     * Constructor
     *
     * @access public
     *
     * @param int $storagePid Storage folder of the documents, or 0 for any folder
     * @param int $maxPages Maximum number of pages of a PDF
     * @param int $resolution Resolution of rendered vector images and of raster images without resolution in DPI
     */
    public function __construct(
        protected readonly int $storagePid,
        protected readonly int $maxPages,
        protected readonly int $resolution
    ) {
    }

    /**
     * Check whether the PHP extension "imagick" required for generating PDFs is loaded.
     *
     * @access public
     *
     * @static
     *
     * @return bool
     */
    public static function isAvailable(): bool
    {
        return extension_loaded('imagick');
    }

    /**
     * Generate a PDF with one page per page of the given items.
     *
     * @access public
     *
     * @param PdfItem[] $items
     *
     * @return string The PDF
     *
     * @throws PdfServiceException if the PDF cannot be generated
     */
    public function generate(array $items): string
    {
        if (!self::isAvailable()) {
            throw new PdfServiceException('The PDF service requires the PHP extension "imagick"', 501, 1764000101);
        }
        $pageCount = array_sum(array_map(fn (PdfItem $item) => $item->getPageCount(), $items));
        if ($pageCount > $this->maxPages) {
            throw new PdfServiceException(
                'The PDF would have ' . $pageCount . ' pages, but at most ' . $this->maxPages . ' pages are allowed',
                400,
                1764000102
            );
        }

        $this->setResourceLimits();

        $pdf = new \Imagick();
        try {
            foreach ($items as $item) {
                $document = $this->getDocument($item->recordId);
                for ($page = $item->startPage; $page <= $item->endPage; $page++) {
                    $image = $this->renderPage($document, $item, $page);
                    $pdf->addImage($image);
                    $image->clear();
                }
            }
            $pdf->setFormat('pdf');
            return $pdf->getImagesBlob();
        } catch (\ImagickException $e) {
            throw new PdfServiceException('The PDF could not be generated: ' . $e->getMessage(), 500, 1764000103, $e);
        } finally {
            $pdf->clear();
        }
    }

    /**
     * Limit the resources used by ImageMagick, so that large or malicious images cannot exhaust the server.
     *
     * @access protected
     *
     * @return void
     */
    protected function setResourceLimits(): void
    {
        \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, self::MEMORY_LIMIT);
        \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_DISK, self::DISK_LIMIT);
        // Not available with ImageMagick 6
        foreach (['RESOURCETYPE_WIDTH' => self::SIZE_LIMIT, 'RESOURCETYPE_HEIGHT' => self::SIZE_LIMIT, 'RESOURCETYPE_TIME' => self::TIME_LIMIT] as $type => $limit) {
            if (defined(\Imagick::class . '::' . $type)) {
                \Imagick::setResourceLimit(constant(\Imagick::class . '::' . $type), $limit);
            }
        }
    }

    /**
     * Get the document with the given record ID.
     *
     * @access protected
     *
     * @param string $recordId
     *
     * @return AbstractDocument
     *
     * @throws PdfServiceException if the document is not found or cannot be loaded
     */
    protected function getDocument(string $recordId): AbstractDocument
    {
        if (isset($this->documents[$recordId])) {
            return $this->documents[$recordId];
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_dlf_documents');
        $queryBuilder
            ->select('location')
            ->from('tx_dlf_documents')
            ->where($queryBuilder->expr()->eq('record_id', $queryBuilder->createNamedParameter($recordId)))
            ->setMaxResults(1);
        if ($this->storagePid > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($this->storagePid, Connection::PARAM_INT)));
        }
        $location = $queryBuilder->executeQuery()->fetchOne();
        if (!is_string($location) || $location === '') {
            throw new PdfServiceException('There is no document with record ID "' . $recordId . '"', 404, 1764000104);
        }

        // The location of an indexed document is trusted like in the plugins.
        $document = AbstractDocument::getInstance($location, ['storagePid' => $this->storagePid], isTrustedLocation: true);
        if ($document === null) {
            throw new PdfServiceException('The document with record ID "' . $recordId . '" cannot be loaded', 502, 1764000105);
        }
        return $this->documents[$recordId] = $document;
    }

    /**
     * Render a page of a document as image for the PDF.
     *
     * @access protected
     *
     * @param AbstractDocument $document
     * @param PdfItem $item The item containing the page
     * @param int $page Physical page number
     *
     * @return \Imagick
     *
     * @throws PdfServiceException if the page image is not found or cannot be read
     * @throws \ImagickException
     */
    protected function renderPage(AbstractDocument $document, PdfItem $item, int $page): \Imagick
    {
        [$url, $mimeType] = $this->getPageImage($document, $item->recordId, $page);
        // The image URL is part of the trusted document; redirect targets are still validated.
        $content = Helper::getUrl($url, true);
        if (!is_string($content) || $content === '') {
            throw new PdfServiceException('The image of page ' . $page . ' of "' . $item->recordId . '" cannot be loaded', 502, 1764000106);
        }

        $image = new \Imagick();
        $scale = 1.0;
        $density = $this->resolution;
        if ($mimeType === 'image/svg+xml') {
            // Get the size of the vector image in its own units, then render it with the configured resolution.
            $probe = new \Imagick();
            $probe->setFormat('svg');
            $probe->pingImageBlob($content);
            $naturalWidth = $probe->getImageWidth();
            $probe->clear();
            $image->setFormat('svg');
            $image->setResolution($this->resolution, $this->resolution);
            $image->readImageBlob($content);
            $scale = $naturalWidth > 0 ? $image->getImageWidth() / $naturalWidth : 1.0;
        } else {
            $image->readImageBlob($content);
            $imageResolution = $image->getImageResolution();
            if (($imageResolution['x'] ?? 0) > 1) {
                $density = (int) round($imageResolution['x']);
            }
        }

        // Use the first frame only (e.g. of multi-page TIFF files) and remove transparency.
        $image->setFirstIterator();
        $frame = $image->getImage();
        $image->clear();
        $frame->setImageBackgroundColor('white');
        $frame->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);

        if ($item->cutout !== null) {
            $this->cropImage($frame, $item, $page, $scale);
        }
        if ($item->rotation !== 0) {
            $frame->rotateImage('white', $item->rotation);
        }
        $frame->setImagePage(0, 0, 0, 0);

        $frame->setImageFormat('jpeg');
        $frame->setImageCompression(\Imagick::COMPRESSION_JPEG);
        $frame->setImageCompressionQuality(self::JPEG_QUALITY);
        $frame->setImageUnits(\Imagick::RESOLUTION_PIXELSPERINCH);
        $frame->setImageResolution($density, $density);
        return $frame;
    }

    /**
     * Get the URL and MIME type of the image of a page.
     *
     * @access protected
     *
     * @param AbstractDocument $document
     * @param string $recordId Record ID of the document for error messages
     * @param int $page Physical page number
     *
     * @return string[] URL and MIME type
     *
     * @throws PdfServiceException if the page or its image does not exist
     */
    protected function getPageImage(AbstractDocument $document, string $recordId, int $page): array
    {
        $pageId = $document->physicalStructure[$page] ?? null;
        if ($pageId === null) {
            throw new PdfServiceException('Document "' . $recordId . '" has no page ' . $page, 404, 1764000107);
        }
        $files = $document->physicalStructureInfo[$pageId]['files'] ?? [];
        foreach (UseGroupsConfiguration::getInstance()->getDownloadImage() as $fileGroup) {
            if (!empty($files[$fileGroup])) {
                $url = $document->getFileLocation($files[$fileGroup]);
                $mimeType = $document->getFileMimeType($files[$fileGroup]);
                if ($mimeType === 'application/vnd.kitodo.iiif') {
                    // Request the whole image from the IIIF image service.
                    $url = rtrim($url, '/') . '/full/max/0/default.jpg';
                    $mimeType = 'image/jpeg';
                }
                if ($url !== '') {
                    return [$url, $mimeType];
                }
            }
        }
        throw new PdfServiceException('Page ' . $page . ' of document "' . $recordId . '" has no image', 404, 1764000108);
    }

    /**
     * Crop the image to the cutout of the item.
     *
     * @access protected
     *
     * @param \Imagick $image
     * @param PdfItem $item
     * @param int $page Physical page number for error messages
     * @param float $scale Factor from the units of the cutout to the pixels of the image
     *
     * @return void
     *
     * @throws PdfServiceException if the cutout is outside of the image
     * @throws \ImagickException
     */
    protected function cropImage(\Imagick $image, PdfItem $item, int $page, float $scale): void
    {
        [$x1, $y1, $x2, $y2] = array_map(fn (float $value) => $value * $scale, $item->cutout ?? []);
        $width = $image->getImageWidth();
        $height = $image->getImageHeight();
        $left = (int) round(max(0, min($x1, $x2)));
        $top = (int) round(max(0, min($y1, $y2)));
        $right = (int) round(min($width, max($x1, $x2)));
        $bottom = (int) round(min($height, max($y1, $y2)));
        if ($right <= $left || $bottom <= $top) {
            throw new PdfServiceException(
                'The cutout ' . implode(',', $item->cutout ?? []) . ' is outside of page ' . $page . ' of "' . $item->recordId . '"',
                400,
                1764000109
            );
        }
        $image->cropImage($right - $left, $bottom - $top, $left, $top);
    }
}
