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

use Kitodo\Dlf\Common\AbstractDocument;
use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Middleware\Embedded3dViewer;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Controller class for plugin 'Toolbox'.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class ToolboxController extends AbstractController
{
    /**
     * Former names of tools that were renamed. A configuration that still
     * uses a former name renders the tool under its new name.
     *
     * @var array<string, string> The new names of tools by their former names
     */
    private const RENAMED_TOOLS = [
        // renamed in Kitodo.Presentation 8.0.0, needs to be kept until version 9.0.0
        'pdfDownloadTool' => 'fileDownloadTool',
    ];

    /**
     * @access private
     * @var AbstractDocument This holds the current document
     */
    private AbstractDocument $currentDocument;

    /**
     * The main method of the plugin
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function mainAction(): ResponseInterface
    {
        // Load current document.
        $this->loadDocument();

        $this->view->assign('double', $this->requestData['double']);

        if (!$this->isDocMissingOrEmpty()) {
            $this->currentDocument = $this->document->getCurrentDocument();
        }

        $this->renderTools();
        $this->view->assignMultiple(
            [
                'pageUid' => $this->pageUid,
                'requestData' => $this->requestData,
                'uniqueId' => $this->uniqueId,
            ]
        );

        return $this->htmlResponse();
    }

    /**
     * Renders tool in the toolbox.
     *
     * @access private
     *
     * @return void
     */
    private function renderTools(): void
    {
        if (!empty($this->settings['tools'])) {

            $tools = explode(',', $this->settings['tools']);
            $toolsToRender = [];
            foreach ($tools as $tool) {
                if (isset(self::RENAMED_TOOLS[$tool])) {
                    $this->logger->notice('The toolbox tool "' . $tool . '" was renamed to "' . self::RENAMED_TOOLS[$tool] . '". Please update the configuration of the toolbox plugin.');
                    $tool = self::RENAMED_TOOLS[$tool];
                }
                $this->renderToolByName($tool);
                $toolsToRender[$tool] = true;
            }
            $this->view->assign('tools', $toolsToRender);
        }
    }

    /**
     * Renders tool by the name in the toolbox.
     *
     * @access private
     *
     * @param string $tool name
     *
     * @return void
     */
    private function renderToolByName(string $tool): void
    {
        $functionName = 'render' . ucfirst($tool);
        if (!method_exists($this, $functionName)) {
            if ($functionName != 'renderRotationTool' && $functionName != 'renderZoomTool') {
                // rotation and zoom tool do not need a function, because they only render the buttons, no view arguments are needed
                $this->logger->warning('Incorrect tool configuration: "' . $this->settings['tools'] . '". Tool "' . $tool . '" does not exist.');
            }
            return;
        }
        $this->$functionName();
    }

    /**
     * Get the model.
     *
     * Gets the model by parameter or from the configured file group of the document.
     *
     * @access private
     *
     * @return array<string, string> Array with model URL and format.
     */
    private function getModel(): array
    {
        $modelUrl = '';
        $mimeType = '';
        if (!empty($this->requestData['model'])) {
            $modelUrl = $this->requestData['model'];
        } elseif (!($this->isDocMissingOrEmpty() || empty($this->useGroupsConfiguration->getModel()))) {
            $this->setPage();
            if (isset($this->requestData['page'])) {
                $file = $this->getFile($this->requestData['page'], $this->useGroupsConfiguration->getModel());
                $modelUrl = $file['url'] ?? '';
                $mimeType = $file['mimetype'] ?? '';
            }
        }
        return ['url' => $modelUrl, 'format' => $this->getModelFormat($modelUrl, $mimeType)];
    }

    /**
     * Get the score file.
     *
     * @return string
     */
    private function getScoreFile(): string
    {
        $currentPhysPage = '';
        $scoreFile = '';
        if ($this->requestData['page']) {
            $currentPhysPage = $this->currentDocument->physicalStructure[$this->requestData['page']];
        } elseif (!empty($this->currentDocument->physicalStructure)) {
            $currentPhysPage = $this->currentDocument->physicalStructure[1];
        }

        if (!empty($currentPhysPage)) {
            $useGroups = $this->useGroupsConfiguration->getScore();
            foreach ($useGroups as $useGroup) {
                $currentPhysicalPage = $this->currentDocument->physicalStructureInfo[$currentPhysPage];
                if (is_array($currentPhysicalPage) && array_key_exists('files', $currentPhysicalPage)) {
                    $files = $currentPhysicalPage['files'];
                    if (is_array($files) && array_key_exists($useGroup, $files)) {
                        $scoreFile = $files[$useGroup];
                    }
                }
            }
        }
        return $scoreFile;
    }

    /**
     * Get image's URL and MIME type information's.
     *
     * @access private
     *
     * @param int $page Page number
     *
     * @return array<string, string> Array of image information's.
     */
    private function getImage(int $page): array
    {
        // Get @USE value of METS fileGroup.
        $image = $this->getFile($page, $this->useGroupsConfiguration->getDownloadImage());
        if (isset($image['mimetype'])) {
            $fileExtension = Helper::getFileExtensionsForMimeType($image['mimetype']);
            if ($image['mimetype'] == 'image/jpg') {
                $image['mimetypeLabel'] = ' (JPG)'; // "image/jpg" is not a valid MIME type, so we need to handle it separately.
            } else {
                $image['mimetypeLabel'] = !empty($fileExtension) ? ' (' . strtoupper($fileExtension[0]) . ')' : '';
            }
        }
        return $image;
    }

    /**
     * Renders the add document tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderMultiViewAddSourceTool(): void
    {
        if ($this->getMultiViewPluginConfig() === null) {
            $this->logger->debug("The multiview plugin is not configured.");
            return;
        }

        $this->view->assign('multiViewAddSourceTool', true);
    }

    /**
     * Renders the annotation tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderAnnotationTool(): void
    {
        if ($this->isDocMissingOrEmpty()) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();

        $annotationContainers = $this->currentDocument->physicalStructureInfo[$this->currentDocument->physicalStructure[$this->requestData['page']]]['annotationContainers'];
        if (
            $annotationContainers != null
            && count($annotationContainers) > 0
        ) {
            $this->view->assign('annotationTool', true);
        } else {
            $this->view->assign('annotationTool', false);
        }
    }

    /**
     * Renders the audio video tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderAudioVideoTool(): void
    {
        if (
            $this->isDocMissingOrEmpty()
            || empty($this->useGroupsConfiguration->getImage())
        ) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();
        $page = $this->requestData['page'] ?? 0;
        $audioLabelImage = $this->getImage($page);

        if (!empty($audioLabelImage) && Helper::filterFilesByMimeType($audioLabelImage, ['image'], ['JPG'])) {
            // assign flag to view if Audio Label Image is available
            $this->view->assign('hasAudioLabelImage', true);
        }
    }

    /**
     * Renders the fulltext download tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderFulltextDownloadTool(): void
    {
        if ($this->isDocOrFulltextMissingOrEmpty()) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();

        // Get text download.
        $this->view->assign('fulltextDownload', !$this->isFullTextEmpty());
    }

    /**
     * Renders the fulltext tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderFulltextTool(): void
    {
        if ($this->isDocOrFulltextMissingOrEmpty()) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();

        if (!$this->isFullTextEmpty()) {
            $this->view->assign('fulltext', true);
            $this->view->assign('activateFullTextInitially', MathUtility::forceIntegerInRange($this->settings['activateFullTextInitially'], 0, 1, 0));
        } else {
            $this->view->assign('fulltext', false);
        }
    }

    /**
     * Renders the score tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderScoreTool(): void
    {
        if (
            $this->isDocMissingOrEmpty()
            || empty($this->useGroupsConfiguration->getScore())
        ) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        if (isset($this->settings['midiPlayerSoundFont'])) {
            $this->view->assign('scoreMidiPlayerSoundFont', $this->settings['midiPlayerSoundFont']);
        }
        $this->view->assign('score', !empty($this->getScoreFile()));
    }

    /**
     * Renders the image download tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderImageDownloadTool(): void
    {
        if (
            $this->isDocMissingOrEmpty()
            || empty($this->useGroupsConfiguration->getDownloadImage())
        ) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();
        $page = $this->requestData['page'] ?? 0;

        $imageArray = [];
        // Get left or single page download.
        $image = $this->getImage($page);
        if (Helper::filterFilesByMimeType($image, ['image'], true)) {
            $imageArray[0] = $image;
        }

        if ($this->requestData['double'] == 1) {
            $image = $this->getImage($page + 1);
            if (Helper::filterFilesByMimeType($image, ['image'], true)) {
                $imageArray[1] = $image;
            }
        }

        $this->view->assign('imageDownload', $imageArray);
    }

    /**
     * Get file's URL and MIME type
     *
     * @access private
     *
     * @param int $page Page number
     * @param string[] $fileGrps Array of file groups
     *
     * @return array<string, string> Array of file information
     */
    private function getFile(int $page, array $fileGrps): array
    {
        $file = [];
        if (!empty($this->currentDocument->physicalStructure)) {
            if (!array_key_exists($page, $this->currentDocument->physicalStructure)) {
                $this->logger->warning('Page number "' . $page . '" not found in Document (' . $this->document->getLocation() . ') mets:structMap');
                return $file;
            }

            $physicalStructureInfo = $this->currentDocument->physicalStructureInfo[$this->currentDocument->physicalStructure[$page]] ?? null;
            // Iterate backwards over the file groups
            // e.g. `MAX` is used first when configuration order is `DEFAULT,MAX`
            while ($fileGrp = @array_pop($fileGrps)) {
                if (isset($physicalStructureInfo['files'][$fileGrp])) {
                    $fileId = $physicalStructureInfo['files'][$fileGrp];
                    if (!empty($fileId)) {
                        $file['url'] = $this->currentDocument->getDownloadLocation($fileId);
                        $file['mimetype'] = $this->currentDocument->getFileMimeType($fileId);
                        break;
                    } else {
                        $this->logger->warning('File not found in fileGrp "' . $fileGrp . '" in Document (' . $this->document->getLocation() . ')');
                    }
                } else {
                    $this->logger->warning('fileGrp "' . $fileGrp . '" not found in Document (' . $this->document->getLocation() . ') mets:fileSec');
                }
            }
        }
        return $file;
    }

    /**
     * Renders the image manipulation tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderImageManipulationTool(): void
    {
        // Set parent element for initialization.
        $parentContainer = !empty($this->settings['parentContainer']) ? $this->settings['parentContainer'] : '.tx-dlf-tools-imagemanipulation';

        $this->view->assign('imageManipulation', true);
        $this->view->assign('parentContainer', $parentContainer);
    }

    /**
     * Renders the model download tool
     * Renders the model download tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderModelDownloadTool(): void
    {
        $model = $this->getModel();
        if ($model['url'] === '') {
            $this->logger->debug("Model URL could not be determined");
            return;
        }
        $this->view->assign('modelUrl', $model['url']);
    }


    /**
     * Renders the viewer selection tool
     * Renders the viewer selection tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     * @throws InsufficientFolderAccessPermissionsException
     */
    private function renderViewerSelectionTool(): void
    {
        $model = $this->getModel();
        if ($model['format'] === '') {
            $this->logger->debug("Model format could not be determined");
            return;
        }

        $viewers = [];
        /** @var StorageRepository $storageRepository */
        $storageRepository = GeneralUtility::makeInstance(StorageRepository::class);
        $defaultStorage = $storageRepository->getDefaultStorage();
        if ($defaultStorage->hasFolder(Embedded3dViewer::VIEWER_FOLDER)) {
            $viewerFolders = $defaultStorage->getFoldersInFolder($defaultStorage->getFolder(Embedded3dViewer::VIEWER_FOLDER));
            if (count($viewerFolders) > 0) {
                /** @var YamlFileLoader $yamlFileLoader */
                $yamlFileLoader = GeneralUtility::makeInstance(YamlFileLoader::class);
                foreach ($viewerFolders as $viewerFolder) {
                    if ($viewerFolder->hasFile(Embedded3dViewer::VIEWER_CONFIG_YML)) {
                        $fileIdentifier = $viewerFolder->getFile(Embedded3dViewer::VIEWER_CONFIG_YML)->getIdentifier();
                        $viewerConfig = $yamlFileLoader->load($defaultStorage->getName() . $fileIdentifier)["viewer"];
                        if (!empty($viewerConfig["supportedModelFormats"]) && in_array($model['format'], array_map('strtolower', $viewerConfig["supportedModelFormats"]))) {
                            $viewers[] = (object) ['id' => $viewerFolder->getName(), 'name' => $viewerConfig["name"] ?? $viewerFolder->getName()];
                        }
                    }
                }
                $this->view->assign('viewers', $viewers);
            }
        }
    }

    /**
     * Renders the file download tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderFileDownloadTool(): void
    {
        if (
            $this->isDocMissingOrEmpty()
            || empty($this->useGroupsConfiguration->getDownloadFile())
        ) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();

        // Get single page downloads.
        $this->view->assign('pageLink', $this->getPageLink());
        // Get work download.
        $this->view->assign('workLink', $this->getWorkLink());

        $this->view->assign('scoreLinks', !empty($this->getScoreFile()));
    }

    /**
     * Get page's download link
     *
     * @access private
     *
     * @return array<int, array{url: string, isPdf: bool}> Link to downloadable page with its PDF flag
     */
    private function getPageLink(): array
    {
        $firstPage = [];
        $secondPage = [];
        $pageNumber = $this->requestData['page'] ?? 0;
        $useGroups = $this->useGroupsConfiguration->getDownloadFile();
        $currentDocument = $this->currentDocument;
        $physicalStructure = $currentDocument->physicalStructure;
        $physicalStructureInfo = $currentDocument->physicalStructureInfo;
        // Get image link.
        while ($useGroup = array_shift($useGroups)) {
            if (!empty($physicalStructure)) {
                $firstFile = $physicalStructureInfo[$physicalStructure[$pageNumber]]['files'][$useGroup] ?? '';
                if (!empty($firstFile)) {
                    $firstPage = $this->getFileInfo($firstFile);
                    // Get second page, too, if double page view is activated.
                    if (
                        $this->requestData['double']
                        && $pageNumber < $currentDocument->numPages
                    ) {
                        $nextPage = $pageNumber + 1;
                        if (array_key_exists($nextPage, $physicalStructure)) {
                            $secondFile = $physicalStructureInfo[$physicalStructure[$nextPage]]['files'][$useGroup] ?? '';
                            if (!empty($secondFile)) {
                                $secondPage = $this->getFileInfo($secondFile);
                            }
                        }
                    }
                    break;
                }
            }
        }

        if (empty($firstPage)) {
            $this->logger->warning('File not found in fileGrps "' . $this->extConf['files']['useGroupsDownloadFile'] . '"');
            return [];
        }

        $pageLink = [$firstPage];
        if (!empty($secondPage)) {
            $pageLink[1] = $secondPage;
        }
        return $pageLink;
    }

    /**
     * Get work's download link
     *
     * @access private
     *
     * @return array{}|array{url: string, isPdf: bool} Download link with its PDF flag
     */
    private function getWorkLink(): array
    {
        $workLink = [];
        $useGroups = $this->useGroupsConfiguration->getDownloadFile();
        $currentDocument = $this->currentDocument;
        $physicalStructure = $currentDocument->physicalStructure;
        $physicalStructureInfo = $currentDocument->physicalStructureInfo;
        // Get work link.
        while ($useGroup = array_shift($useGroups)) {
            if (!empty($physicalStructure)) {
                $file = $physicalStructureInfo[$physicalStructure[0]]['files'][$useGroup] ?? '';
                if (!empty($file)) {
                    $workLink = $this->getFileInfo($file);
                    break;
                } else {
                    $details = $currentDocument->getLogicalStructure($currentDocument->getToplevelId());
                    if (!empty($details['files'][$useGroup])) {
                        $workLink = $this->getFileInfo($details['files'][$useGroup]);
                        break;
                    }
                }
            }
        }
        if (empty($workLink)) {
            $this->logger->warning('File not found in fileGrps "' . $this->extConf['files']['useGroupsDownloadFile'] . '"');
        }
        return $workLink;
    }


    /**
     * Get file info for given file id.
     *
     * @access private
     *
     * @param string $id
     *
     * @return array{url: string, isPdf: bool}
     */
    private function getFileInfo(string $id): array
    {
        return [
            'url' => $this->currentDocument->getFileLocation($id),
            'isPdf' => $this->currentDocument->getFileMimeType($id) === 'application/pdf',
        ];
    }

    /**
     * Renders the searchInDocument tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderSearchInDocumentTool(): void
    {
        if (
            $this->isDocOrFulltextMissingOrEmpty()
            || (empty($this->settings['solrcore']) && empty($this->settings['solrCoreUid']))
        ) {
            // Quit without doing anything if required variables are not set.
            return;
        }

        $this->setPage();

        // Quit if no fulltext file is present
        if ($this->isFullTextEmpty()) {
            return;
        }

        $viewArray = [
            'labelQueryUrl' => $this->settings['queryInputName'],
            'labelStart' => $this->settings['startInputName'],
            'labelId' => $this->settings['idInputName'],
            'labelPid' => $this->settings['pidInputName'] ?? null,
            'labelPageUrl' => $this->settings['pageInputName'],
            'labelHighlightWord' => $this->settings['highlightWordInputName'],
            'labelEncrypted' => $this->settings['encryptedInputName'],
            'documentId' => $this->getCurrentDocumentId(),
            'solrEncrypted' => $this->getEncryptedCoreName() ?: ''
        ];

        $this->view->assign('searchInDocument', $viewArray);
    }

    /**
     * Get current document id. As default the uid will be used.
     * In case there is defined documentIdUrlSchema then the id will
     * extracted from this URL.
     *
     * @access private
     *
     * @return string with current document id
     */
    private function getCurrentDocumentId(): string
    {
        $id = $this->document->getUid();

        if ($id !== null && $id > 0) {
            // we found the document uid
            return (string) $id;
        } else {
            $id = $this->requestData['id'];
            if (!GeneralUtility::isValidUrl($id)) {
                // we found no valid URI --> something unexpected we cannot search within.
                return '';
            }
        }

        // example: https://host.de/items/*id*/record
        if (!empty($this->settings['documentIdUrlSchema'])) {
            $arr = explode('*', $this->settings['documentIdUrlSchema']);

            if (count($arr) == 2) {
                $id = explode($arr[0], $id)[0];
            } elseif (count($arr) == 3) {
                $sub = substr($id, strpos($id, $arr[0]) + strlen($arr[0]), strlen($id));
                $id = substr($sub, 0, strpos($sub, $arr[2]) ?: null);
            }
        }
        return $id;
    }

    /**
     * Get the encrypted Solr core name
     *
     * @access private
     *
     * @return string with encrypted core name
     */
    private function getEncryptedCoreName(): string
    {
        // Get core name.
        $name = Helper::getIndexNameFromUid($this->settings['solrcore'], 'tx_dlf_solrcores');
        // Encrypt core name.
        if (!empty($name)) {
            $name = Helper::encrypt($name);
        }
        return $name ?: '';
    }

    /**
     * Check if the full text is empty.
     *
     * @access private
     *
     * @return bool true if empty, false otherwise
     */
    private function isFullTextEmpty(): bool
    {
        $useGroups = $this->useGroupsConfiguration->getFulltext();
        $currentDocument = $this->document->getCurrentDocument();
        while ($useGroup = array_shift($useGroups)) {
            if (isset($this->requestData['page']) && !empty($currentDocument->physicalStructure)) {
                $pagePhysicalStructureInfo = $currentDocument->physicalStructureInfo[$currentDocument->physicalStructure[$this->requestData['page']]] ?? [];
                $files = $pagePhysicalStructureInfo['files'] ?? [];
                if (!empty($files[$useGroup])) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Renders the rotation tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderRotationTool(): void
    {
        // Empty function, no view arguments needed
    }

    /**
     * Renders the zoom tool (used in template)
     * @SuppressWarnings("PHPMD.UnusedPrivateMethod")
     *
     * @access private
     *
     * @return void
     */
    private function renderZoomTool(): void
    {
        // Empty function, no view arguments needed
    }
}
