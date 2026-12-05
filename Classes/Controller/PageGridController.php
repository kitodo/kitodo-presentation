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

namespace Kitodo\Dlf\Controller;

use Kitodo\Dlf\Pagination\PageGridPagination;
use Kitodo\Dlf\Pagination\PageGridPaginator;
use Psr\Http\Message\ResponseInterface;

/**
 * Controller class for the plugin 'Page Grid'.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class PageGridController extends AbstractController
{
    /**
     * The main method of the plugin
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function mainAction(): ResponseInterface
    {
        $placeholder = $this->getFileSetting('placeholder', 'image');
        $this->view->assign('placeholder', $placeholder !== '' ? $placeholder : 'EXT:dlf/Resources/Public/Images/PageGridPlaceholder.jpg');

        $this->loadDocument();
        if (
            $this->isDocMissingOrEmpty()
            || empty($this->useGroupsConfiguration->getThumbnail())
        ) {
            // Quit without doing anything if required variables are not set.
            return $this->htmlResponse();
        }

        $entryArray = [];

        $numPages = $this->document->getCurrentDocument()->numPages;
        // Iterate through visible page set and display thumbnails.
        for ($i = 1; $i <= $numPages; $i++) {
            $foundEntry = $this->getEntry($i, $this->useGroupsConfiguration->getThumbnail());
            $foundEntry['state'] = 'no';
            $entryArray[] = $foundEntry;
        }

        // Get current page from request data because the parameter is shared between plugins
        $currentPage = $this->requestData['page'] ?? 1;

        // mark currently active page
        $entryArray[$currentPage - 1]['state'] = 'cur';

        $itemsPerPage = $this->settings['paginate']['itemsPerPage'] ?? 25;

        $pageGridPaginator = new PageGridPaginator($entryArray, $currentPage, $itemsPerPage);
        $pageGridPagination = new PageGridPagination($pageGridPaginator);

        $pagination = $this->buildSimplePagination($pageGridPagination, $pageGridPaginator);
        $this->view->assignMultiple([ 'pagination' => $pagination, 'paginator' => $pageGridPaginator ]);

        $this->view->assign('docUid', $this->requestData['id']);

        return $this->htmlResponse();
    }

    /**
     * Renders entry for one page of the current document.
     *
     * @access protected
     *
     * @param int $number The page to render
     * @param string[] $fileGrpThumbs the file group(s) of thumbs
     *
     * @return array<string,string|int> The rendered entry ready for fluid
     */
    protected function getEntry(int $number, array $fileGrpThumbs): array
    {
        $currentDocument = $this->document->getCurrentDocument();
        $physicalStructureInfo = $currentDocument->physicalStructureInfo[$currentDocument->physicalStructure[$number]];
        $entry = [];
        // Set pagination.
        $entry['pagination'] = htmlspecialchars($physicalStructureInfo['orderlabel']);
        $entry['page'] = $number;
        $entry['thumbnail'] = '';

        // Get thumbnail or placeholder. A page without a file in any of the
        // configured file groups has no "files" entry at all.
        $files = $physicalStructureInfo['files'] ?? [];
        foreach ($fileGrpThumbs as $thumb) {
            if (array_key_exists($thumb, $files)) {
                $fileId = $files[$thumb];
                $entry['thumbnail'] = $currentDocument->getFileLocation($fileId);
                break;
            }
        }
        return $entry;
    }
}
