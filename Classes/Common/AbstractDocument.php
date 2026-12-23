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

namespace Kitodo\Dlf\Common;

use Kitodo\Dlf\Configuration\UseGroupsConfiguration;
use Kitodo\Dlf\Domain\Model\Format;
use Kitodo\Dlf\Domain\Repository\DocumentRepository;
use Kitodo\Dlf\Domain\Repository\FormatRepository;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use Ubl\Iiif\Presentation\Common\Model\AbstractIiifEntity;
use Ubl\Iiif\Presentation\Common\Model\Resources\IiifResourceInterface;
use Ubl\Iiif\Tools\IiifHelper;

/**
 * Document class for the 'dlf' extension
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 *
 * @abstract
 *
 * @property int $configPid this holds the PID for the configuration
 * @property-read array<string, array<string, string>> $formats this holds the configuration for all supported metadata encodings
 * @property bool $formatsLoaded flag with information if the available metadata formats are loaded
 * @property-read bool $hasFulltext flag with information if there are any fulltext files available
 * @property array<string, mixed> $lastSearchedPhysicalPage the last searched logical and physical page
 * @property bool $logicalStructureLoaded flag with information if the logical structure is loaded
 * @property-read mixed[] $logicalUnits deprecated alias for logicalStructure; use getLogicalStructure()
 * @property-read mixed[] $metadataArray this holds the documents' parsed metadata array
 * @property bool $metadataArrayLoaded flag with information if the metadata array is loaded
 * @property-read int $numPages the holds the total number of pages; deprecated, use getTotalPages()
 * @property-read int $parentId this holds the UID of the parent document or zero if not multi-volumed
 * @property-read mixed[] $physicalStructure this holds ordered physical node IDs; deprecated, use getPhysicalStructure()
 * @property-read mixed[] $physicalStructureInfo this holds the physical structure metadata; deprecated, use getPhysicalStructure()
 * @property bool $physicalStructureLoaded flag with information if the physical structure is loaded
 * @property array<string, string> $rawTextArray this holds the documents' raw text pages with their corresponding structMap//div's ID (METS) or Range / Manifest / Sequence ID (IIIF) as array key
 * @property-read string $recordId the METS file's / IIIF manifest's record identifier
 * @property-read int $rootId this holds the UID of the root document or zero if not multi-volumed
 * @property-read array<string, mixed[]> $smLinks this holds the smLinks between logical and physical structMap
 * @property bool $smLinksLoaded flag with information if the smLinks are loaded
 * @property-read array<int, mixed[]> $tableOfContents this holds the logical structure
 * @property bool $tableOfContentsLoaded flag with information if the table of contents is loaded
 * @property-read string $thumbnail this holds the document's thumbnail location
 * @property bool $thumbnailLoaded flag with information if the thumbnail is loaded
 * @property \SimpleXMLElement $xml this holds the whole XML file as \SimpleXMLElement object
 */
abstract class AbstractDocument
{
    /**
     * @access protected
     * @var Logger This holds the logger
     */
    protected Logger $logger;

    /**
     * @access protected
     * @var int This holds the PID for the configuration
     */
    protected int $configPid = 0;

    /**
     * @access public
     * @static
     * @var string The extension key
     */
    public static string $extKey = 'dlf';

    /**
     * @access protected
     * @var FormatRepository This holds the format repository
     */
    protected FormatRepository $formatRepository;

    /**
     * @access protected
     * @var array<string, array<string, string>> Additional information about files (e.g., ADMID), indexed by ID.
     */
    protected array $fileInfos = [];

    /**
     * @access protected
     * @var array<string, array<string, string>> This holds the configuration for all supported metadata encodings
     *
     * @see loadFormats()
     */
    protected array $formats = [
        'OAI' => [
            'rootElement' => 'OAI-PMH',
            'namespaceURI' => 'http://www.openarchives.org/OAI/2.0/',
        ],
        'METS' => [
            'rootElement' => 'mets',
            'namespaceURI' => 'http://www.loc.gov/METS/',
        ],
        'XLINK' => [
            'rootElement' => 'xlink',
            'namespaceURI' => 'http://www.w3.org/1999/xlink',
        ]
    ];

    /**
     * @access protected
     * @var bool Are the available metadata formats loaded?
     *
     * @see $formats
     */
    protected bool $formatsLoaded = false;

    /**
     * Are there any fulltext files available? This also includes IIIF text annotations
     * with motivation 'painting' if Kitodo.Presentation is configured to store text
     * annotations as fulltext.
     *
     * @access protected
     * @var bool
     */
    protected bool $hasFulltext = false;

    /**
     * @access protected
     * @var array<string, mixed> Last searched logical and physical page
     */
    protected array $lastSearchedPhysicalPage = [
        'logicalPage' => null,
        'physicalPage' => null
    ];

    /**
     * @access protected
     * @var mixed[] This holds the logical structure
     */
    protected array $logicalStructure = [];

    /**
     * @access protected
     * @var bool Is the logical structure loaded?
     */
    protected bool $logicalStructureLoaded = false;

    /**
     * This holds the documents' parsed metadata array with their corresponding
     * structMap//div's ID (METS) or Range / Manifest / Sequence ID (IIIF) as array key
     *
     * @access protected
     * @var array<mixed, array<string, mixed[]>>
     */
    protected array $metadataArray = [];

    /**
     * @access protected
     * @var bool Is the metadata array loaded?
     *
     * @see $metadataArray
     */
    protected bool $metadataArrayLoaded = false;

    /**
     * @access protected
     * @var int The holds the total number of pages
     */
    protected int $totalPages = 0;

    /**
     * @access protected
     * @var int This holds the UID of the parent document or zero if not multi-volumed
     */
    protected int $parentId = 0;

    /**
     * @access protected
     * @var array<string, mixed[]> This holds physical structure metadata, keyed by node ID
     */
    protected array $physicalStructure = [];

    /**
     * @access protected
     * @var bool Is the physical structure loaded?
     *
     * @see $physicalStructure
     */
    protected bool $physicalStructureLoaded = false;

    /**
     * @access protected
     * @var int This holds the PID of the document or zero if not in database
     */
    protected int $pid = 0;

    /**
     * This holds the documents' raw text pages with their corresponding
     * structMap//div's ID (METS) or Range / Manifest / Sequence ID (IIIF) as array key
     *
     * @access protected
     * @var array<string, string>
     */
    protected array $rawTextArray = [];

    /**
     * @access protected
     * @var string The METS file's / IIIF manifest's record identifier
     */
    protected string $recordId = '';

    /**
     * @access protected
     * @var int This holds the UID of the root document or zero if not multi-volumed
     */
    protected int $rootId = 0;

    /**
     * @access protected
     * @var bool Is the root id loaded?
     *
     * @see $rootId
     */
    protected bool $rootIdLoaded = false;

    /**
     * @access protected
     * @var array<string, mixed[]> This holds the smLinks between logical and physical structMap
     */
    protected array $smLinks = [
        'l2p' => [],
        'p2l' => []
    ];

    /**
     * @access protected
     * @var bool Are the smLinks loaded?
     *
     * @see $smLinks
     */
    protected bool $smLinksLoaded = false;

    /**
     * This holds the logical structure
     *
     * @access protected
     * @var array<int, mixed[]>
     */
    protected array $tableOfContents = [];

    /**
     * @access protected
     * @var bool Is the table of contents loaded?
     *
     * @see $tableOfContents
     */
    protected bool $tableOfContentsLoaded = false;

    /**
     * @access protected
     * @var string This holds the document's thumbnail location
     */
    protected string $thumbnail = '';

    /**
     * @access protected
     * @var bool Is the document's thumbnail location loaded?
     *
     * @see $thumbnail
     */
    protected bool $thumbnailLoaded = false;

    /**
     * @access protected
     * @var string This holds the toplevel structure's "@ID" (METS) or the manifest's "@id" (IIIF)
     */
    protected string $toplevelId = '';

    /**
     * Holds the configured useGroups as array.
     *
     * @access protected
     * @var UseGroupsConfiguration
     */
    protected UseGroupsConfiguration $useGroupsConfiguration;

    /**
     * @access protected
     * @var \SimpleXMLElement This holds the whole XML file as \SimpleXMLElement object
     */
    protected \SimpleXMLElement $xml;

    /**
     * This gets the location of a downloadable file for a physical page or track
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the file node (METS) or the "@id" property of the IIIF resource
     *
     * @return string The file's location as URL
     */
    abstract public function getDownloadLocation(string $id): string;

    /**
     * This gets all file information stored in single array.
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the file node (METS) or the "@id" property of the IIIF resource
     *
     * @return array<string, string>|null The set of file information
     */
    abstract public function getFileInfo(string $id): ?array;

    /**
     * This gets the location of a file representing a physical page or track
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the file node (METS) or the "@id" property of the IIIF resource
     *
     * @return string The file's location as URL
     */
    abstract public function getFileLocation(string $id): string;

    /**
     * This gets the MIME type of file representing a physical page or track
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the file node
     *
     * @return string The file's MIME type
     */
    abstract public function getFileMimeType(string $id): string;

    /**
     * This extracts the OCR full text for a physical structure node / IIIF Manifest / Canvas. Text might be
     * given as ALTO for METS or as annotations or ALTO for IIIF resources.
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the physical structure node (METS) or the "@id" property
     * of the Manifest / Range (IIIF)
     *
     * @return string The OCR full text
     */
    abstract public function getFullText(string $id): string;

    /**
     * Returns the complete logical structure, keyed by node ID.
     *
     * @access public
     *
     * @return mixed[] The logical structure
     */
    public function getLogicalStructure(): array
    {
        if (!$this->logicalStructureLoaded) {
            $this->loadLogicalStructure('', true);
            $this->logicalStructureLoaded = true;
            $this->tableOfContentsLoaded = true;
        }

        return $this->logicalStructure;
    }

    /**
     * Returns details about a logical structure node.
     *
     * @access public
     *
     * @param string $id The logical node / resource ID
     *
     * @return mixed[] The logical structure node's details
     */
    public function getLogicalStructureNode(string $id): array
    {
        if (empty($id)) {
            return [];
        }

        if (empty($this->logicalStructure[$id])) {
            $this->loadLogicalStructure($id);
        }

        return $this->logicalStructure[$id] ?? [];
    }

    /**
     * Loads logical structure data into the logical structure cache.
     *
     * @access protected
     *
     * @abstract
     *
     * @param string $id The logical node / resource ID, or empty for the top-level structure
     * @param bool $recursive Whether to recursively load children / resources
     *
     * @return void
     */
    abstract protected function loadLogicalStructure(string $id = '', bool $recursive = false): void;

    /**
     * This extracts all the metadata for a logical structure node
     *
     * @access public
     *
     * @abstract
     *
     * @param string $id The "@ID" attribute of the logical structure node (METS) or the "@id" property
     * of the Manifest / Range (IIIF)
     *
     * @return mixed[] The logical structure node's / the IIIF resource's parsed metadata array
     */
    abstract public function getMetadata(string $id): array;

    /**
     * This returns the ID of the toplevel logical structure node
     *
     * @access public
     *
     * @abstract
     *
     * @return string The logical structure node's ID
     */
    abstract public function getToplevelId(): string;

    /**
     * Analyze the document if it contains any fulltext that needs to be indexed.
     *
     * @access protected
     *
     * @abstract
     *
     * @return void
     */
    abstract protected function ensureHasFulltextIsSet(): void;

    /**
     * This ensures that the recordId, if existent, is retrieved from the document
     *
     * @access protected
     *
     * @abstract
     *
     * @param int $pid ID of the configuration page with the recordId config
     *
     * @return void
     */
    abstract protected function establishRecordId(int $pid): void;

    /**
     * This sets some basic class properties
     *
     * @access protected
     *
     * @abstract
     *
     * @param string $location The location URL of the XML file to parse
     * @param mixed[] $settings The extension settings
     *
     * @return void
     */
    abstract protected function init(string $location, array $settings): void;

    /**
     * This loads physical structure and physical structure info if it has not been loaded yet.
     *
     * @access protected
     *
     * @abstract
     *
     * @return void
     */
    abstract protected function loadPhysicalStructure(): void;

    /**
     * Format specific part of building the document's metadata array
     *
     * @access protected
     *
     * @abstract
     *
     * @return void
     */
    abstract protected function prepareMetadataArray(): void;

    /**
     * Reuse any document object that might have been already loaded to determine whether document is METS or IIIF
     *
     * @access protected
     *
     * @abstract
     *
     * @param \SimpleXMLElement|IiifResourceInterface $preloadedDocument any instance that has already been loaded
     *
     * @return bool true if $preloadedDocument can actually be reused, false if it has to be loaded again
     */
    abstract protected function setPreloadedDocument($preloadedDocument): bool;

    /**
     * This returns the smLinks between logical and physical structMap (METS) and models the
     * relation between IIIF Canvases and Manifests / Ranges in the same way
     *
     * @access protected
     *
     * @abstract
     *
     * @return mixed[] The links between logical and physical nodes / Range, Manifest and Canvas
     */
    abstract protected function magicGetSmLinks(): array;

    /**
     * This returns the document's thumbnail location
     *
     * @access protected
     *
     * @abstract
     *
     * @return string The document's thumbnail location
     */
    abstract protected function magicGetThumbnail(): string;

    /**
     * This is a singleton class, thus an instance must be created by this method
     *
     * @access public
     *
     * @static
     *
     * @param string $location The URL of XML file or the IRI of the IIIF resource
     * @param mixed[] $settings
     * @param bool $forceReload Force reloading the document instead of returning the cached instance
     * @param bool $isTrustedLocation Whether the location originates from a
     *                               trusted source (a database record or the
     *                               configuration) instead of user input.
     *                               Untrusted locations are only fetched if
     *                               their host is allowed to be fetched, which
     *                               prevents server-side request forgery.
     *
     * @return AbstractDocument|null Instance of this class, either MetsDocument or IiifManifest
     */
    public static function &getInstance(string $location, array $settings = [], bool $forceReload = false, bool $isTrustedLocation = false)
    {
        // Create new instance depending on format (METS or IIIF) ...
        $documentFormat = null;
        $xml = null;
        $iiif = null;
        $instance = null;

        $cacheManager = GeneralUtility::makeInstance(DocumentCacheManager::class);

        if (!$forceReload) {
            $instance = $cacheManager->get($location);
            if ($instance === DocumentCacheManager::LOAD_FAILED) {
                // A previous attempt to load this location failed; do not
                // fetch it over the network again on every request.
                $instance = null;
                return $instance;
            }
            if ($instance !== false) {
                return $instance;
            }
        }

        $cacheManager->remove($location);
        $instance = null;

        // Try to load a file from the url
        if (GeneralUtility::isValidUrl($location)) {
            if (!$isTrustedLocation && !Helper::isUrlAllowed($location)) {
                // A refused location is not a failed load, so it must not be
                // remembered in the fail cache: otherwise an untrusted request
                // for the location of a stored document would make the trusted
                // loads of that document fail as well.
                Helper::warning('Refused to load document from "' . $location . '" because its host is not allowed.');
                return $instance;
            }
            // Helper::getUrl() validates the host of an untrusted location
            // again, because it has to send the request to the addresses
            // that it validated. Redirect targets are validated as well.
            $content = Helper::getUrl($location, $isTrustedLocation);
            if (is_string($content)) {
                $xml = Helper::getXmlFileAsString($content);
                if ($xml !== false) {
                    $xml->registerXPathNamespace('mets', 'http://www.loc.gov/METS/');
                    $xpathResult = $xml->xpath('//mets:mets');
                    $documentFormat = !empty($xpathResult) ? 'METS' : null;
                } else {
                    // Try to load file as IIIF resource instead.
                    $contentAsJsonArray = json_decode($content, true);
                    if ($contentAsJsonArray !== null) {
                        $iiif = self::loadIiifResource($contentAsJsonArray);
                    }
                }
            }
        } else {
            Helper::error('Invalid file location "' . $location . '" for document loading');
        }

        if ($xml instanceof \SimpleXMLElement && $documentFormat == 'METS') {
            $instance = new MetsDocument($location, $xml, $settings);
        } elseif ($iiif instanceof IiifResourceInterface) {
            $instance = new IiifManifest($location, $iiif, $settings);
        }

        if ($instance !== null) {
            $cacheManager->set($location, $instance);
        } else {
            // Remember the failed load so that the same unloadable location
            // is not fetched over the network again on every request.
            $cacheManager->setFail($location);
        }

        return $instance;
    }

    /**
     * This returns the first corresponding physical page number of a given logical page label
     *
     * @access public
     *
     * @param string $logicalPage The label (or a part of the label) of the logical page
     *
     * @return int The physical page number
     */
    public function getPhysicalPage(string $logicalPage): int
    {
        if (
            !empty($this->lastSearchedPhysicalPage['logicalPage'])
            && $this->lastSearchedPhysicalPage['logicalPage'] == $logicalPage
        ) {
            return $this->lastSearchedPhysicalPage['physicalPage'];
        } else {
            $physicalPage = 0;
            foreach ($this->getPhysicalStructure() as $page) {
                if (str_contains($page['orderlabel'], $logicalPage)) {
                    $this->lastSearchedPhysicalPage['logicalPage'] = $logicalPage;
                    $this->lastSearchedPhysicalPage['physicalPage'] = $physicalPage;
                    return $physicalPage;
                }
                $physicalPage++;
            }
        }
        return 1;
    }

    /**
     * Returns the document's physical structure metadata keyed by node ID.
     *
     * @access public
     *
     * @return mixed[] Physical structure metadata keyed by node ID, ordered by "@ORDER" / IIIF canvases
     */
    public function getPhysicalStructure(): array
    {
        $this->loadPhysicalStructure();
        return $this->physicalStructure;
    }

    /**
     * Returns metadata for the document's physical structure node by its id.
     *
     * @access public
     *
     * @param string $id
     *
     * @return mixed[] The physical structure metadata for given id
     */
    public function getPhysicalStructureNode(string $id): array
    {
        if (!empty($id)) {
            return $this->getPhysicalStructure()[$id] ?? [];
        }
        return [];
    }

    /**
     * Returns metadata for the document's physical structure node by page assigned to physical structure.
     *
     * @access public
     *
     * @param int $page
     *
     * @return mixed[] The physical structure metadata for given page assigned to physical structure
     */
    public function getPhysicalStructureNodeByPage(int $page): array
    {
        return array_values($this->getPhysicalStructure())[$page] ?? [];
    }

    /**
     * Returns file for the document's physical structure node by its id
     * and fileGrp '@USE' attribute.
     *
     * @access public
     *
     * @param string $id
     * @param string $useGroup
     *
     * @return string The file of physical structure metadata for given id
     * and '@USE' attribute
     */
    public function getPhysicalStructureNodeFile(string $id, string $useGroup): string
    {
        if (!empty($useGroup)) {
            return $this->getPhysicalStructureNodeFiles($id)[$useGroup] ?? '';
        }
        return '';
    }

    /**
     * Returns file for the document's physical structure node by page assigned
     * to physical structure and fileGrp '@USE' attribute.
     *
     * @access public
     *
     * @param int $page
     * @param string $useGroup
     *
     * @return string The file of physical structure metadata for given page assigned
     * to physical structure and '@USE' attribute
     */
    public function getPhysicalStructureNodeFileByPage(int $page, string $useGroup): string
    {
        $node = $this->getPhysicalStructureNodeByPage($page);
        return $this->getPhysicalStructureNodeFile($node['id'] ?? '', $useGroup);

    }

    /**
     * Returns files for the document's physical structure node by its id
     * and optionally fileGrp '@USE' attribute.
     *
     * @access public
     *
     * @param string $id
     *
     * @return mixed[] The files of physical structure metadata for given id
     */
    public function getPhysicalStructureNodeFiles(string $id): array
    {
        if (!empty($id)) {
            return $this->getPhysicalStructure()[$id]['files'] ?? [];
        }
        return [];
    }

    /**
     * Returns files for the document's physical structure node by page assigned
     * to physical structure.
     *
     * @access public
     *
     * @param int $page
     *
     * @return mixed[] The files of physical structure metadata for given page assigned
     * to physical structure
     */
    public function getPhysicalStructureNodeFilesByPage(int $page): array
    {
        $node = $this->getPhysicalStructureNodeByPage($page);
        return $this->getPhysicalStructureNodeFiles($node['id'] ?? '');
    }

    /**
     * This determines a title for the given document
     *
     * @access public
     *
     * @static
     *
     * @param int $uid The UID of the document
     * @param bool $recursive Search superior documents for a title, too?
     *
     * @return string The title of the document itself or a parent document
     */
    public static function getTitle(int $uid, bool $recursive = false): string
    {
        $title = '';
        // Sanitize input.
        $uid = max($uid, 0);
        if ($uid) {
            $document = GeneralUtility::makeInstance(DocumentRepository::class)->findByUid($uid);

            if ($document !== null) {
                // Get title information.
                $title = $document->getTitle();
                $partOf = $document->getPartof();
                // Search parent documents recursively for a title?
                if (
                    $recursive
                    && empty($title)
                    && $partOf
                    && $partOf != $uid
                ) {
                    $title = self::getTitle($partOf, true);
                }
            } else {
                Helper::warning('No document with UID ' . $uid . ' found or document not accessible');
            }
        } else {
            Helper::error('Invalid UID ' . $uid . ' for document');
        }
        return $title;
    }

    /**
     * This extracts all the metadata for the toplevel logical structure node / resource
     *
     * @access public
     *
     * @return mixed[] The logical structure node's / resource's parsed metadata array
     */
    public function getToplevelMetadata(): array
    {
        $toplevelMetadata = $this->getMetadata($this->getToplevelId());
        // Add information from METS structural map to toplevel metadata array.
        if ($this instanceof MetsDocument) {
            $this->addMetadataFromMets($toplevelMetadata, $this->getToplevelId());
        }
        // Set record identifier for METS file / IIIF manifest if not present.
        if (array_key_exists('record_id', $toplevelMetadata)) {
            if (
                !empty($this->recordId)
                && !in_array($this->recordId, $toplevelMetadata['record_id'])
            ) {
                array_unshift($toplevelMetadata['record_id'], $this->recordId);
            }
        }
        return $toplevelMetadata;
    }

    /**
     * This returns the total number of pages and/or tracks
     *
     * @access public
     *
     * @return int The total number of pages and/or tracks
     */
    public function getTotalPages(): int
    {
        $this->loadPhysicalStructure();
        return $this->totalPages;
    }

    /**
     * Traverse a logical (sub-) structure tree to find the structure with the requested logical id and return its depth.
     *
     * @access protected
     *
     * @param mixed[] $structure logical structure array
     * @param int $depth current tree depth
     * @param string $logId ID of the logical structure whose depth is requested
     *
     * @return int|bool false if structure with $logId is not a child of this substructure,
     * or the actual depth.
     */
    protected function getTreeDepth(array $structure, int $depth, string $logId): int|bool
    {
        foreach ($structure as $element) {
            if ($element['id'] == $logId) {
                return $depth;
            } elseif (array_key_exists('children', $element)) {
                $foundInChildren = $this->getTreeDepth($element['children'], $depth + 1, $logId);
                if ($foundInChildren !== false) {
                    return $foundInChildren;
                }
            }
        }
        return false;
    }

    /**
     * Get the tree depth of a logical structure element within the table of content
     *
     * @access public
     *
     * @param string $logId The id of the logical structure element whose depth is requested
     *
     * @return bool|int tree depth as integer or false if no element with $logId exists within the TOC.
     */
    public function getStructureDepth(string $logId): bool|int
    {
        return $this->getTreeDepth($this->magicGetTableOfContents(), 1, $logId);
    }

    /**
     * Register all available data formats
     *
     * @access protected
     *
     * @return void
     */
    protected function loadFormats(): void
    {
        if (!$this->formatsLoaded && $this->configPid > 0) {
            $formats = $this->formatRepository->findAll();

            /** @var Format $format */
            foreach ($formats as $format) {
                $this->formats[$format->getType()] = [
                    'rootElement' => $format->getRoot(),
                    'namespaceURI' => $format->getNamespace(),
                    'class' => $format->getClass()
                ];
            }

            $this->formatsLoaded = true;
        }
    }

    /**
     * Load IIIF resource from resource.
     *
     * @access protected
     *
     * @static
     *
     * @param mixed[]|string $resource IIIF resource. Can be an IRI, the JSON document as string
     * or a dictionary in form of a PHP associative array
     *
     * @return NULL|AbstractIiifEntity An instance of the IIIF resource
     */
    protected static function loadIiifResource(array|string $resource): mixed
    {
        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::$extKey, 'iiif');
        IiifHelper::setUrlReader(IiifUrlReader::getInstance());
        IiifHelper::setMaxThumbnailHeight($extConf['thumbnailHeight']);
        IiifHelper::setMaxThumbnailWidth($extConf['thumbnailWidth']);
        return IiifHelper::loadIiifResource($resource);
    }

    /**
     * Register all available namespaces for a \SimpleXMLElement object
     *
     * @access protected
     *
     * @param \SimpleXMLElement|\DOMXPath &$obj \SimpleXMLElement or \DOMXPath object
     *
     * @return void
     */
    protected function registerNamespaces(&$obj): void
    {
        $this->loadFormats();
        // Do we have a \SimpleXMLElement or \DOMXPath object?
        if ($obj instanceof \SimpleXMLElement) {
            $method = 'registerXPathNamespace';
        } elseif ($obj instanceof \DOMXPath) {
            $method = 'registerNamespace';
        } else {
            $this->logger->error('Given object is neither a SimpleXMLElement nor a DOMXPath instance');
            return;
        }
        // Register metadata format's namespaces.
        foreach ($this->formats as $enc => $conf) {
            $obj->$method(strtolower($enc), $conf['namespaceURI']);
        }
    }

    /**
     * Initialize metadata array with empty values.
     *
     * @access protected
     *
     * @param string $format of the document eg. METS
     * @param bool $isAdministrative If true, the metadata is for administrative purposes and needs to have record_id
     *
     * @return array<string, mixed[]> Initialized metadata array
     */
    protected function initializeMetadata(string $format, bool $isAdministrative = false): array
    {
        return [
            'title' => [],
            'title_sorting' => [],
            'description' => [],
            'author' => [],
            'holder' => [],
            'place' => [],
            'year' => [],
            'prod_id' => [],
            'record_id' => [],
            'opac_id' => [],
            'union_id' => [],
            'urn' => [],
            'purl' => [],
            'type' => [],
            'volume' => [],
            'volume_sorting' => [],
            'date' => [],
            'license' => [],
            'terms' => [],
            'restrictions' => [],
            'out_of_print' => [],
            'rights_info' => [],
            'collection' => [],
            'owner' => [],
            'mets_label' => [],
            'mets_orderlabel' => [],
            'document_format' => [$format],
            'is_administrative' => [$isAdministrative]
        ];
    }

    /**
     * This returns $this->configPid via __get()
     *
     * @access protected
     *
     * @return int The PID of the metadata definitions
     */
    protected function magicGetConfigPid(): int
    {
        return $this->configPid;
    }

    /**
     * This returns $this->hasFulltext via __get()
     *
     * @access protected
     *
     * @return bool Are there any fulltext files available?
     */
    protected function magicGetHasFulltext(): bool
    {
        $this->ensureHasFulltextIsSet();
        return $this->hasFulltext;
    }

    /**
     * This magic method is called each time an invisible property is referenced from the object
     * It builds an array of the document's metadata
     *
     * @access protected
     *
     * @return array<array<string, array<mixed>>|int> Array of metadata with their corresponding logical structure node ID as key
     */
    protected function magicGetMetadataArray(): array
    {
        if ($this->configPid == 0) {
            $this->logger->error('Invalid PID for metadata definitions');
            return [];
        }
        if (
            !$this->metadataArrayLoaded
            || $this->metadataArray[0] != $this->configPid // @phpstan-ignore-line
        ) {
            $this->prepareMetadataArray();
            $this->metadataArray[0] = $this->configPid; // @phpstan-ignore-line
            $this->metadataArrayLoaded = true;
        }
        return $this->metadataArray;
    }

    /**
     * This returns $this->numPages via __get()
     *
     * @access protected
     *
     * @return int The total number of pages and/or tracks
     */
    protected function magicGetNumPages(): int
    {
        return $this->getTotalPages();
    }

    /**
     * This returns $this->parentId via __get()
     *
     * @access protected
     *
     * @return int The UID of the parent document or zero if not applicable
     */
    protected function magicGetParentId(): int
    {
        return $this->parentId;
    }

    /**
     * This returns the physical structure via __get().
     *
     * @access protected
     *
     * @return mixed[] The physical structure ordered by page / canvas
     */
    protected function magicGetPhysicalStructure(): array
    {
        return array_column($this->getPhysicalStructure(), 'id');
    }

    /**
     * This returns the physical structure metadata via __get().
     *
     * @access protected
     *
     * @return mixed[] The physical structure metadata
     */
    protected function magicGetPhysicalStructureInfo(): array
    {
        return $this->getPhysicalStructure();
    }

    /**
     * This returns $this->recordId via __get()
     *
     * @access protected
     *
     * @return string The METS file's / IIIF manifest's record identifier
     */
    protected function magicGetRecordId(): string
    {
        return $this->recordId;
    }

    /**
     * This returns $this->rootId via __get()
     *
     * @access protected
     *
     * @return int The UID of the root document or zero if not applicable
     */
    protected function magicGetRootId(): int
    {
        if (!$this->rootIdLoaded) {
            if ($this->parentId) {
                $parent = self::getInstance((string) $this->parentId, ['storagePid' => $this->configPid]);
                $this->rootId = $parent->rootId;
            }
            $this->rootIdLoaded = true;
        }
        return $this->rootId;
    }

    /**
     * This builds an array of the document's logical structure
     *
     * @access protected
     *
     * @return array<int, mixed[]> Array of structure nodes' id, label, type and physical page indexes/mptr / Canvas link with original hierarchy preserved
     */
    protected function magicGetTableOfContents(): array
    {
        // Is there no logical structure array yet?
        if (!$this->tableOfContentsLoaded) {
            // Get all logical structures.
            $this->getLogicalStructure();
        }
        return $this->tableOfContents;
    }

    /**
     * This sets $this->configPid via __set()
     *
     * @access protected
     *
     * @param int $value The new PID for the metadata definitions
     *
     * @return void
     */
    protected function _setConfigPid(int $value): void
    {
        if ($this->configPid == 0) {
            $this->configPid = max($value, 0);
        }
    }

    /**
     * This is a singleton class, thus the constructor should be private/protected
     * (Get an instance of this class by calling AbstractDocument::getInstance())
     *
     * @access protected
     *
     * @param string $location The location URL of the XML file to parse
     * @param \SimpleXMLElement|IiifResourceInterface $preloadedDocument Either null or the \SimpleXMLElement
     * or IiifResourceInterface that has been loaded to determine the basic document format.
     * @param mixed[] $settings The extension settings
     *
     * @return void
     */
    protected function __construct(string $location, $preloadedDocument, array $settings = [])
    {
        // Note: Any change here might require an update in function __sleep
        // of class MetsDocument and class IiifManifest, too.
        $storagePid = array_key_exists('storagePid', $settings) ? max((int) $settings['storagePid'], 0) : 0;
        if ($storagePid == 0) {
            try {
                $configurationManager = GeneralUtility::makeInstance(ConfigurationManagerInterface::class);
                $typoScript = $configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT);
                $storagePid = (int) ($typoScript['plugin.']['tx_dlf.']['settings.']['storagePid'] ?? 0);
                $settings['storagePid'] = $storagePid;
            } catch (\Exception $e) {
                // If the configuration manager is not available, we cannot determine the storagePid from TypoScript.
            }
        }
        $this->configPid = $storagePid;
        $this->useGroupsConfiguration = UseGroupsConfiguration::getInstance();
        $this->formatRepository = GeneralUtility::makeInstance(FormatRepository::class);
        $this->formatRepository->useStoragePid($storagePid);
        $this->setPreloadedDocument($preloadedDocument);
        $this->init($location, $settings);
        $this->establishRecordId($storagePid);
    }

    /**
     * This magic method is called each time an invisible property is referenced from the object
     *
     * @access public
     *
     * @param string $var Name of variable to get
     *
     * @return mixed Value of $this->$var
     */
    public function __get(string $var)
    {
        if ($var === 'physicalStructure' || $var === 'physicalStructureInfo') {
            trigger_error(
                'Accessing the "' . $var . '" property is deprecated; use getPhysicalStructure() instead. This access will be removed in version 9.0.0.',
                E_USER_DEPRECATED
            );
        }
        if ($var === 'numPages') {
            trigger_error(
                'Accessing the "' . $var . '" property is deprecated; use getTotalPages() instead. This access will be removed in version 9.0.0.',
                E_USER_DEPRECATED
            );
        }
        $method = 'magicGet' . ucfirst($var);
        if (
            (!property_exists($this, $var) && !in_array($var, ['physicalStructureInfo', 'logicalUnits', 'numPages'], true))
            || !method_exists($this, $method)
        ) {
            $this->logger->warning('There is no getter function for property "' . $var . '"');
            return null;
        } else {
            return $this->$method();
        }
    }

    /**
     * This magic method is called each time an invisible property is checked for isset() or empty()
     *
     * @access public
     *
     * @param string $var Name of variable to check
     *
     * @return bool true if variable is set and not empty, false otherwise
     */
    public function __isset(string $var): bool
    {
        return !empty($this->__get($var));
    }

    /**
     * This magic method is called each time an invisible property is referenced from the object
     *
     * @access public
     *
     * @param string $var Name of variable to set
     * @param mixed $value New value of variable
     *
     * @return void
     */
    public function __set(string $var, mixed $value): void
    {
        $method = '_set' . ucfirst($var);
        if (
            !property_exists($this, $var)
            || !method_exists($this, $method)
        ) {
            $this->logger->warning('There is no setter function for property "' . $var . '"');
        } else {
            $this->$method($value);
        }
    }
}
