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
 * Error of the PDF service with the HTTP status code of the response.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class PdfServiceException extends \RuntimeException
{
    /**
     * Constructor
     *
     * @access public
     *
     * @param string $message Message shown to the client
     * @param int $statusCode HTTP status code of the response
     * @param int $code Exception code
     * @param \Throwable|null $previous
     */
    public function __construct(string $message, private readonly int $statusCode, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Get the HTTP status code of the response.
     *
     * @access public
     *
     * @return int
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
