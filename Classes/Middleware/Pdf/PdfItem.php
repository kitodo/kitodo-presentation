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

/**
 * One item of a PDF request: a page range of a document with an optional cutout and rotation.
 *
 * The items are passed in the format of the basket plugin with the default setting "pdfparams"
 * ("##docId##,##startpage##,##endpage##,##startx##,##starty##,##endx##,##endy##,##rotation##"), several items
 * are separated by "*" (default setting "pdfparamseparator"). If the start page equals the end page, the basket
 * omits the end page, so an item has either 8 or 7 fields.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class PdfItem
{
    /**
     * @access public
     * @var string Separator of the items
     */
    public const ITEM_SEPARATOR = '*';

    /**
     * Constructor
     *
     * @access public
     *
     * @param string $recordId Record ID of the document
     * @param int $startPage First physical page (1-based)
     * @param int $endPage Last physical page (1-based)
     * @param float[]|null $cutout Cutout as [x1, y1, x2, y2] in pixels of the page image with the origin top left,
     *                             or null for the whole page
     * @param int $rotation Clockwise rotation in degrees
     */
    public function __construct(
        public readonly string $recordId,
        public readonly int $startPage,
        public readonly int $endPage,
        public readonly ?array $cutout = null,
        public readonly int $rotation = 0
    ) {
    }

    /**
     * Get the number of pages of this item.
     *
     * @access public
     *
     * @return int
     */
    public function getPageCount(): int
    {
        return $this->endPage - $this->startPage + 1;
    }

    /**
     * Get a normalized string representation, e.g. for cache identifiers.
     *
     * @access public
     *
     * @return string
     */
    public function toString(): string
    {
        return implode(',', [
            $this->recordId,
            $this->startPage,
            $this->endPage,
            $this->cutout === null ? '' : implode(',', $this->cutout),
            $this->rotation
        ]);
    }

    /**
     * Parse the items of a PDF request.
     *
     * Empty items (e.g. caused by a trailing separator) are ignored.
     *
     * @access public
     *
     * @static
     *
     * @param string $items Items separated by "*"
     *
     * @return PdfItem[]
     *
     * @throws \InvalidArgumentException if an item is invalid or no item is given
     */
    public static function parseItems(string $items): array
    {
        $result = [];
        foreach (explode(self::ITEM_SEPARATOR, $items) as $item) {
            if (trim($item) !== '') {
                $result[] = self::parse($item);
            }
        }
        if (empty($result)) {
            throw new \InvalidArgumentException('No items given', 1764000001);
        }
        return $result;
    }

    /**
     * Parse a single item.
     *
     * @access public
     *
     * @static
     *
     * @param string $item Fields of the item separated by ","
     *
     * @return PdfItem
     *
     * @throws \InvalidArgumentException if the item is invalid
     */
    public static function parse(string $item): PdfItem
    {
        $fields = array_map('trim', explode(',', $item));
        if (count($fields) === 7) {
            // The basket omits the end page if it equals the start page.
            array_splice($fields, 2, 0, [$fields[1]]);
        }
        if (count($fields) !== 8) {
            throw new \InvalidArgumentException('Item "' . $item . '" does not have 7 or 8 fields', 1764000002);
        }
        [$recordId, $startPage, $endPage, $startX, $startY, $endX, $endY, $rotation] = $fields;

        if ($recordId === '') {
            throw new \InvalidArgumentException('Item "' . $item . '" has no record ID', 1764000003);
        }
        if (!ctype_digit($startPage) || !ctype_digit($endPage) || (int) $startPage < 1 || (int) $endPage < (int) $startPage) {
            throw new \InvalidArgumentException('Item "' . $item . '" has an invalid page range', 1764000004);
        }

        $cutout = null;
        $coordinates = [$startX, $startY, $endX, $endY];
        if (implode('', $coordinates) !== '') {
            foreach ($coordinates as $coordinate) {
                if (!is_numeric($coordinate)) {
                    throw new \InvalidArgumentException('Item "' . $item . '" has an invalid cutout', 1764000005);
                }
            }
            $cutout = array_map('floatval', $coordinates);
        }

        if ($rotation !== '' && !is_numeric($rotation)) {
            throw new \InvalidArgumentException('Item "' . $item . '" has an invalid rotation', 1764000006);
        }

        return new self($recordId, (int) $startPage, (int) $endPage, $cutout, ((int) $rotation % 360 + 360) % 360);
    }
}
