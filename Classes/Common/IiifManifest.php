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

use Flow\JSONPath\JSONPath;
use Kitodo\Dlf\Domain\Repository\MetadataRepository;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Ubl\Iiif\Presentation\Common\Model\Resources\AnnotationContainerInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\AnnotationInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\CanvasInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\ContentResourceInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\IiifResourceInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\ManifestInterface;
use Ubl\Iiif\Presentation\Common\Model\Resources\RangeInterface;
use Ubl\Iiif\Presentation\Common\Vocabulary\Motivation;
use Ubl\Iiif\Presentation\V1\Model\Resources\AbstractIiifResource1;
use Ubl\Iiif\Presentation\V2\Model\Resources\AbstractIiifResource2;
use Ubl\Iiif\Presentation\V2\Model\Resources\Canvas2;
use Ubl\Iiif\Presentation\V3\Model\Resources\AbstractIiifResource3;
use Ubl\Iiif\Services\AbstractImageService;
use Ubl\Iiif\Services\Service;
use Ubl\Iiif\Tools\IiifHelper;

/**
 * IiifManifest class for the 'dlf' extension.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 *
 * @property int $configPid this holds the PID for the configuration
 * @property-read array<string, array<string, string>> $formats this holds the configuration for all supported metadata encodings
 * @property bool $formatsLoaded flag with information if the available metadata formats are loaded
 * @property-read bool $hasFulltext flag with information if there are any fulltext files available
 * @property array<string, mixed> $lastSearchedPhysicalPage the last searched logical and physical page
 * @property mixed[] $logicalUnits this holds the logical units
 * @property-read mixed[] $metadataArray this holds the documents' parsed metadata array
 * @property bool $metadataArrayLoaded flag with information if the metadata array is loaded
 * @property-read int $numPages the holds the total number of pages
 * @property-read int $parentId this holds the UID of the parent document or zero if not multi-volumed
 * @property-read mixed[] $physicalStructure this holds the physical structure
 * @property-read mixed[] $physicalStructureInfo this holds the physical structure metadata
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
 * @property string $asJson this holds the manifest file as string for serialization purposes
 * @property ManifestInterface $iiif a PHP object representation of a IIIF manifest
 * @property string $iiifVersion 'IIIF1', 'IIIF2' or 'IIIF3', depending on the API $this->iiif conforms to
 * @property bool $hasFulltextSet flag if document has already been analyzed for presence of the fulltext for the Solr index
 * @property mixed[] $originalMetadataArray this holds the original manifest's parsed metadata array with their corresponding resource (Manifest / Sequence / Range) ID as array key
 * @property mixed[] $mimeTypes this holds the mime types of linked resources in the manifest (extracted during parsing) for later us
 *
 */
final class IiifManifest extends AbstractDocument
{
    /**
     * @access protected
     * @var string This holds the manifest file as string for serialization purposes
     *
     * @see __sleep() / __wakeup()
     */
    private string $asJson = '';

    /**
     * @access protected
     * @var ManifestInterface|null A PHP object representation of a IIIF manifest
     */
    protected ?ManifestInterface $iiif;

    /**
     * @access protected
     * @var string 'IIIF1', 'IIIF2' or 'IIIF3', depending on the API $this->iiif conforms to: IIIF Metadata API 1, IIIF Presentation API 2 or 3
     */
    private string $iiifVersion;

    /**
     * @access protected
     * @var bool Document has already been analyzed if it contains fulltext for the Solr index
     */
    private bool $hasFulltextSet = false;

    /**
     * @access protected
     * @var mixed[] This holds the original manifest's parsed metadata array with their corresponding resource (Manifest / Sequence / Range) ID as array key
     */
    private array $originalMetadataArray = [];

    /**
     * @access protected
     * @var mixed[] Holds the mime types of linked resources in the manifest (extracted during parsing) for later use
     */
    protected array $mimeTypes = [];

    /**
     * @var MetadataRepository
     */
    protected MetadataRepository $metadataRepository;

    /**
     * {@inheritDoc}
     * @see AbstractDocument::establishRecordId()
     */
    protected function establishRecordId(int $pid): void
    {
        if ($this->iiif !== null) {
            $allResults = $this->metadataRepository->findQueryPath($pid, $this->getIiifVersion());
            foreach ($allResults as $resArray) {
                $recordIdPath = $resArray['querypath'];
                if (!empty($recordIdPath)) {
                    try {
                        $this->recordId = $this->iiif->jsonPath($recordIdPath);
                    } catch (\Exception $e) {
                        $this->logger->warning('Could not evaluate JSONPath to get IIIF record ID');
                    }
                }
            }
            // For now, it's a hardcoded ID, not only as a fallback
            if (empty($this->recordId)) {
                $this->recordId = $this->iiif->getId();
            }
        }
    }

    /**
     * Returns a string representing the Metadata / Presentation API version which the IIIF resource
     * conforms to. This is used for example to extract metadata according to configured patterns.
     *
     * @access public
     *
     * @return string 'IIIF1' if the resource is a Metadata API 1 resource, 'IIIF2' / 'IIIF3' if
     * the resource is a Presentation API 2 / 3 resource
     */
    public function getIiifVersion(): string
    {
        if (!isset($this->iiifVersion)) {
            if ($this->iiif instanceof AbstractIiifResource1) {
                $this->iiifVersion = 'IIIF1';
            } elseif ($this->iiif instanceof AbstractIiifResource2) {
                $this->iiifVersion = 'IIIF2';
            } elseif ($this->iiif instanceof AbstractIiifResource3) {
                $this->iiifVersion = 'IIIF3';
            }
        }
        return $this->iiifVersion;
    }

    /**
     * Initializes the manifest structure for a given IIIF ID.
     *
     * @access private
     *
     * @param string $iiifId
     *
     * @return void
     */
    private function initializeManifestStructure(string $iiifId): void
    {
        $this->physicalStructureInfo[$iiifId] = [
            'id' => $iiifId,
            'dmdId' => $iiifId,
            'label' => $this->iiif->getLabelForDisplay(),
            'orderlabel' => $this->iiif->getLabelForDisplay(),
            'type' => 'physSequence',
            'contentIds' => null,
        ];
    }

    /**
     * Process given canvas to extract and set physical structure metadata, file information and annotation containers.
     *
     * @access private
     *
     * @param string $iiifId
     * @param string $canvasId
     * @param CanvasInterface $canvas
     * @param mixed[] $fileUseThumbs
     * @param mixed[] $fileUses
     *
     * @return void
     */
    private function processCanvas(string $iiifId, string $canvasId, CanvasInterface $canvas, array $fileUseThumbs, array $fileUses): void
    {
        $thumbnailUrl = $canvas->getThumbnailUrl();

        // Put thumbnails in thumbnail filegroup if empty
        if (!empty($thumbnailUrl) && empty($this->physicalStructureInfo[$iiifId]['files'][$fileUseThumbs[0]])) {
            $this->physicalStructureInfo[$iiifId]['files'][$fileUseThumbs[0]] = $thumbnailUrl;
        }

        // Base structural metadata info
        $this->physicalStructureInfo[$canvasId] = [
            'id' => $canvasId,
            'dmdId' => null,
            'label'  => $canvas->getLabelForDisplay(),
            'orderlabel' => $canvas->getLabelForDisplay(),
            'type' => 'page',
            'contentIds' => null,
            'annotationContainers' => null,
        ];

        $this->processCanvasAnnotations($canvasId, $canvas);
        $this->setFileUseFulltext($canvasId, $canvas);
        $this->processCanvasImages($canvasId, $canvas, $fileUses);

        if (!empty($thumbnailUrl)) {
            $thumbKey = $fileUseThumbs[0] ?? $fileUseThumbs;
            $this->physicalStructureInfo[$canvasId]['files'][$thumbKey] = $thumbnailUrl;
        }

        $this->setFileUseDownload($canvasId, $canvas);
    }

    /**
     * Process canvas annotations.
     *
     * @access private
     *
     * @param string $canvasId
     * @param CanvasInterface $canvas
     *
     * @return void
     */
    private function processCanvasAnnotations(string $canvasId, CanvasInterface $canvas): void
    {
        $containers = $canvas->getPossibleTextAnnotationContainers(Motivation::PAINTING);
        if (empty($containers)) {
            return;
        }

        $this->physicalStructureInfo[$canvasId]['annotationContainers'] = [];
        foreach ($containers as $annotationContainer) {
            $this->physicalStructureInfo[$canvasId]['annotationContainers'][] = $annotationContainer->getId();

            if ($this->getIndexAnnotations() === 1) {
                $this->hasFulltext = true;
                $this->hasFulltextSet = true;
            }
        }
    }

    /**
     * Process canvas images.
     *
     * @access private
     *
     * @param string $canvasId
     * @param CanvasInterface $canvas
     * @param mixed[] $fileUses
     *
     * @return void
     */
    private function processCanvasImages(string $canvasId, CanvasInterface $canvas, array $fileUses): void
    {
        if (empty($fileUses)) {
            return;
        }

        $imageAnnotations = $canvas->getImageAnnotations();
        if (empty($imageAnnotations)) {
            return;
        }

        $image = $imageAnnotations[0];
        $body = $image->getBody();

        if ($body instanceof ContentResourceInterface) {
            foreach ($fileUses as $fileUse) {
                $this->physicalStructureInfo[$canvasId]['files'][$fileUse] = $body->getId();
            }
        }
    }

    /**
     * @see AbstractDocument::getDownloadLocation()
     */
    public function getDownloadLocation(string $id): string
    {
        $fileLocation = $this->getFileLocation($id);
        $resource = $this->iiif->getContainedResourceById($fileLocation);
        if ($resource instanceof AbstractImageService) {
            return $resource->getImageUrl();
        }
        return $fileLocation;
    }

    /**
     * @see AbstractDocument::getFileInfo()
     */
    public function getFileInfo(string $id): ?array
    {
        if (empty($this->fileInfos[$id]['location'])) {
            $this->fileInfos[$id]['location'] = $this->getFileLocation($id);
        }

        if (empty($this->fileInfos[$id]['mimeType'])) {
            $this->fileInfos[$id]['mimeType'] = $this->getFileMimeType($id);
        }

        return $this->fileInfos[$id] ?? null;
    }

    /**
     * @see AbstractDocument::getFileLocation()
     */
    public function getFileLocation(string $id): string
    {
        $resource = $this->iiif->getContainedResourceById($id);
        if (isset($resource)) {
            if ($resource instanceof CanvasInterface) {
                // TODO: Cannot call method getSingleService() on array<Ubl\Iiif\Presentation\Common\Model\Resources\AnnotationInterface>.
                // @phpstan-ignore-next-line
                return (!empty($resource->getImageAnnotations()) && $resource->getImageAnnotations()->getSingleService() != null) ? $resource->getImageAnnotations()[0]->getSingleService()->getId() : $id;
            } elseif ($resource instanceof ContentResourceInterface) {
                return $resource->getSingleService() instanceof Service ? $resource->getSingleService()->getId() : $id;
            } elseif ($resource instanceof AbstractImageService) {
                return $resource->getId();
            } elseif ($resource instanceof AnnotationContainerInterface) {
                return $id;
            }
        }
        return $id;
    }

    /**
     * @see AbstractDocument::getFileMimeType()
     */
    public function getFileMimeType(string $id): string
    {
        $fileResource = $this->iiif->getContainedResourceById($id);
        if ($fileResource instanceof CanvasInterface) {
            $format = "application/vnd.kitodo.iiif";
        } elseif ($fileResource instanceof AnnotationInterface) {
            $format = "application/vnd.kitodo.iiif";
        } elseif ($fileResource instanceof ContentResourceInterface) {
            if ($fileResource->isText() || $fileResource->isImage() && ($fileResource->getSingleService() == null || !($fileResource->getSingleService() instanceof AbstractImageService))) {
                // Support static images without an image service
                return $fileResource->getFormat();
            }
            $format = "application/vnd.kitodo.iiif";
        } elseif ($fileResource instanceof AbstractImageService) {
            $format = "application/vnd.kitodo.iiif";
        } else {
            // Assumptions: this can only be the thumbnail and the thumbnail is a jpeg - TODO determine mimetype
            $format = "image/jpeg";
        }
        return $format;
    }

    /**
     * @see AbstractDocument::getLogicalStructure()
     */
    public function getLogicalStructure(string $id, bool $recursive = false): array
    {
        $details = [];
        if (!$recursive && !empty($this->logicalUnits[$id])) {
            return $this->logicalUnits[$id];
        } elseif (!empty($id)) {
            $logUnits[] = $this->iiif->getContainedResourceById($id);
        } else {
            $logUnits[] = $this->iiif;
        }

        if (!empty($logUnits[0])) {
            /** @var IiifResourceInterface[] $logUnits */
            if (!$recursive) {
                $details = $this->getLogicalStructureInfo($logUnits[0]);
            } else {
                // cache the ranges - they might occur multiple times in the structures "tree" - with full data as well as referenced as id
                $processedStructures = [];
                foreach ($logUnits as $logUnit) {
                    if (!array_search($logUnit->getId(), $processedStructures)) {
                        $this->tableOfContents[] = $this->getLogicalStructureInfo($logUnit, true, $processedStructures);
                    }
                }
            }
        }
        return $details;
    }

    /**
     * Get the details about a IIIF resource (manifest or range) in the logical structure
     *
     * @access protected
     *
     * @param IiifResourceInterface $resource IIIF resource, either a manifest or range.
     * @param bool $recursive Whether to include the child elements
     * @param mixed[] $processedStructures IIIF resources that already have been processed
     *
     * @return array<string, array|string> Logical structure array
     */
    protected function getLogicalStructureInfo(IiifResourceInterface $resource, bool $recursive = false, array &$processedStructures = []): array
    {
        $details = [];
        $details['id'] = $resource->getId();
        $details['dmdId'] = '';
        $details['label'] = $resource->getLabelForDisplay() ?? '';
        $details['orderlabel'] = $resource->getLabelForDisplay() ?? '';
        $details['contentIds'] = '';
        $details['volume'] = '';
        $details['pagination'] = '';

        if ($details['id'] == $this->getToplevelId()) {
            $metadata = $this->getMetadata($details['id']);
            if (!empty($metadata['type'][0])) {
                $details['type'] = $metadata['type'][0];
            }
        }

        $details['thumbnailId'] = $resource->getThumbnailUrl();
        $details['points'] = '';

        // Load structural mapping
        $this->magicGetSmLinks();
        // Load physical structure.
        $this->magicGetPhysicalStructure();

        $this->applyStartCanvasInfo($details, $resource);

        // Keep for later usage.
        $this->logicalUnits[$details['id']] = $details;

        // Walk the structure recursively? And are there any children of the current element?
        if ($recursive) {
            $processedStructures[] = $resource->getId();
            $details['children'] = [];

            if ($resource instanceof ManifestInterface && $resource->getRootRanges() != null) {
                $this->addChildrenFromManifest($details, $resource, $processedStructures);
            } elseif ($resource instanceof RangeInterface) {
                $this->addChildrenFromRange($details, $resource, $processedStructures);
            }
        }

        return $details;
    }

    /**
     * Apply start canvas info (pagination + points) to details if available.
     *
     * @access private
     *
     * @param array<string, mixed> $details Logical structure array to which the start canvas info should be applied
     * @param IiifResourceInterface $resource IIIF resource, either a manifest or range, for which the start canvas info should be applied
     *
     * @return void
     */
    private function applyStartCanvasInfo(array &$details, IiifResourceInterface $resource): void
    {
        if ($resource instanceof ManifestInterface || $resource instanceof RangeInterface) {
            $startCanvas = $resource->getStartCanvasOrFirstCanvas();
            if (isset($startCanvas)) {
                $details['pagination'] = $startCanvas->getLabel();
                $startCanvasIndex = array_search($startCanvas, $this->iiif->getDefaultCanvases(), true);
                if ($startCanvasIndex !== false) {
                    $details['points'] = $startCanvasIndex + 1;
                }
            }
        }
    }

    /**
     * Add children ranges when resource is a ManifestInterface.
     *
     * @access private
     *
     * @param array<string, mixed> $details Logical structure array to which the children should be added
     * @param ManifestInterface $resource IIIF manifest resource for which the children should be added
     * @param mixed[] $processedStructures IIIF resources that already have been processed
     *
     * @return void
     */
    private function addChildrenFromManifest(array &$details, ManifestInterface $resource, array &$processedStructures): void
    {
        $resourceRootRanges = $resource->getRootRanges();

        // Determine ranges to add according to topRange handling
        if (count($resourceRootRanges) == 1 && $resourceRootRanges[0]->isTopRange()) {
            $rangesToAdd = $resourceRootRanges[0]->getMemberRangesAndRanges();
        } else {
            $rangesToAdd = $resourceRootRanges;
        }

        // Normalize into a simple array and iterate
        $rootRanges = [];
        foreach ($rangesToAdd as $range) {
            $rootRanges[] = $range;
        }
        foreach ($rootRanges as $range) {
            if (!in_array($range->getId(), $processedStructures, true)) {
                $details['children'][] = $this->getLogicalStructureInfo($range, true, $processedStructures);
            }
        }
    }

    /**
     * Add children ranges when resource is a RangeInterface.
     *
     * @access private
     *
     * @param array<string, mixed> $details Logical structure array to which the children should be added
     * @param RangeInterface $resource IIIF range resource for which the children should be added
     * @param mixed[] $processedStructures IIIF resources that already have been processed
     *
     * @return void
     */
    private function addChildrenFromRange(array &$details, RangeInterface $resource, array &$processedStructures): void
    {
        $allRanges = $resource->getAllRanges();
        if (!empty($allRanges)) {
            foreach ($allRanges as $range) {
                if (!in_array($range->getId(), $processedStructures, true)) {
                    $details['children'][] = $this->getLogicalStructureInfo($range, true, $processedStructures);
                }
            }
        }
    }

    /**
     * Returns metadata for IIIF resources with the ID $id in there original form in
     * the manifest, but prepared for display to the user.
     *
     * @access public
     *
     * @param string $id the ID of the IIIF resource
     * @param bool $withDescription add description / summary to the return value
     * @param bool $withRights add attribution and license / rights and requiredStatement to the return value
     * @param bool $withRelated add related links / homepage to the return value
     *
     * @return mixed[]
     *
     * @todo This method is still in experimental; the method signature may change.
     */
    public function getManifestMetadata(string $id, bool $withDescription = true, bool $withRights = true, bool $withRelated = true): array
    {
        if (!empty($this->originalMetadataArray[$id])) {
            return $this->originalMetadataArray[$id];
        }
        /** @var IiifResourceInterface $iiifResource */
        $iiifResource = $this->iiif->getContainedResourceById($id);
        $result = [];
        if ($iiifResource != null) {
            if (!empty($iiifResource->getLabel())) {
                $result['label'] = $iiifResource->getLabel();
            }
            if (!empty($iiifResource->getMetadata())) {
                $result['metadata'] = [];
                foreach ($iiifResource->getMetadataForDisplay() as $metadata) {
                    $result['metadata'][$metadata['label']] = $metadata['value'];
                }
            }
            if ($withDescription && !empty($iiifResource->getSummary())) {
                $result["description"] = $iiifResource->getSummaryForDisplay();
            }
            if ($withRights) {
                if (!empty($iiifResource->getRights())) {
                    $result["rights"] = $iiifResource->getRights();
                }
                if (!empty($iiifResource->getRequiredStatement())) {
                    $result["requiredStatement"] = $iiifResource->getRequiredStatementForDisplay();
                }
            }
            if ($withRelated && !empty($iiifResource->getWeblinksForDisplay())) {
                $result["weblinks"] = [];
                foreach ($iiifResource->getWeblinksForDisplay() as $link) {
                    $key = array_key_exists("label", $link) ? $link["label"] : $link["@id"];
                    $result["weblinks"][$key] = $link["@id"];
                }
            }
        }
        return $result;
    }

    /**
     * @see AbstractDocument::getMetadata()
     */
    public function getMetadata(string $id): array
    {
        if (!empty($this->metadataArray[$id]) && $this->metadataArray[0] == $this->configPid) {
            return $this->metadataArray[$id];
        }

        $metadata = $this->initializeMetadata('IIIF');

        $allResults = $this->metadataRepository->findForIiif($this->configPid, $this->getIiifVersion());
        /** @var IiifResourceInterface $iiifResource */
        $iiifResource = $this->iiif->getContainedResourceById($id);
        foreach ($allResults as $resArray) {
            // Set metadata field's value(s).
            if ($resArray['format'] > 0 && !empty($resArray['xpath'])) {
                $values = $this->evaluateJsonPathValues($iiifResource, $resArray['xpath']);
                if (is_array($values)) {
                    $metadata[$resArray['index_name']] = $values;
                }
            }

            // Set default value if applicable.
            $this->setDefaultIfEmpty($metadata, $resArray['index_name'], $resArray['default_value']);

            // Set sorting value if applicable.
            $this->setSortingValue($metadata, $iiifResource, $resArray);
        }
        // Set date to empty string if not present.
        if (empty($metadata['date'][0])) {
            $metadata['date'][0] = '';
        }
        return $metadata;
    }

    /**
     * Evaluate a JSONPath on a IIIF resource and return trimmed values or null if none.
     *
     * @access private
     *
     * @param IiifResourceInterface $iiifResource
     * @param string $xpath
     *
     * @return string[]|null
     */
    private function evaluateJsonPathValues(IiifResourceInterface $iiifResource, string $xpath): ?array
    {
        try {
            $values = $iiifResource->jsonPath($xpath);
        } catch (\Exception $e) {
            // Preserve previous behavior: treat errors as no value
            return null;
        }

        if (is_string($values)) {
            return [trim($values)];
        }

        if ($values instanceof JSONPath && is_array($values->getData()) && count($values->getData()) > 1) {
            $result = [];
            foreach ($values->getData() as $value) {
                $result[] = trim((string) $value);
            }
            return $result;
        }

        return null;
    }

    /**
     * Set default metadata value if no value present yet.
     *
     * @access private
     *
     * @param mixed[] $metadata
     * @param string $indexName
     * @param string $defaultValue
     *
     * @return void
     */
    private function setDefaultIfEmpty(array &$metadata, string $indexName, string $defaultValue): void
    {
        if (empty($metadata[$indexName][0]) && strlen($defaultValue) > 0) {
            $metadata[$indexName] = [$defaultValue];
        }
    }

    /**
     * Evaluate and set sorting metadata if applicable.
     *
     * @access private
     *
     * @param mixed[] $metadata
     * @param IiifResourceInterface $iiifResource
     * @param mixed[] $resArray
     *
     * @return void
     */
    private function setSortingValue(array &$metadata, IiifResourceInterface $iiifResource, array $resArray): void
    {
        if (empty($metadata[$resArray['index_name']]) || !$resArray['is_sortable']) {
            return;
        }

        if ($resArray['format'] > 0 && !empty($resArray['xpath_sorting'])) {
            try {
                $values = $iiifResource->jsonPath($resArray['xpath_sorting']);
            } catch (\Exception $e) {
                $values = null;
            }

            if (is_string($values)) {
                $metadata[$resArray['index_name'] . '_sorting'][0] = [trim($values)];
            } elseif ($values instanceof JSONPath && is_array($values->getData()) && count($values->getData()) > 1) {
                // preserve original behavior where an empty array was set in this branch
                $metadata[$resArray['index_name']] = [];
                foreach ($values->getData() as $value) {
                    $metadata[$resArray['index_name'] . '_sorting'][0] = trim((string) $value);
                }
            }
        }

        if (empty($metadata[$resArray['index_name'] . '_sorting'][0])) {
            $metadata[$resArray['index_name'] . '_sorting'][0] = $metadata[$resArray['index_name']][0];
        }
    }

    /**
     * Construct a link between a range and it's sub ranges and all contained canvases.
     *
     * @access private
     *
     * @param RangeInterface $range Current range whose canvases shall be linked
     *
     * @return void
     */
    private function smLinkRangeCanvasesRecursively(RangeInterface $range): void
    {
        // map range's canvases including all child ranges' canvases
        if (!$range->isTopRange()) {
            foreach ($range->getAllCanvasesRecursively() as $canvas) {
                $this->smLinkCanvasToResource($canvas, $range);
            }
        }
        // recursive call for all ranges
        $allRanges = $range->getAllRanges();
        if (!empty($allRanges)) {
            foreach ($allRanges as $childRange) {
                $this->smLinkRangeCanvasesRecursively($childRange);
            }
        }
    }

    /**
     * Link a single canvas to a containing range
     *
     * @access private
     *
     * @param CanvasInterface $canvas
     * @param IiifResourceInterface $resource
     *
     * @return void
     */
    private function smLinkCanvasToResource(CanvasInterface $canvas, IiifResourceInterface $resource): void
    {
        $this->smLinks['l2p'][$resource->getId()][] = $canvas->getId();
        if (!is_array($this->smLinks['p2l'][$canvas->getId()]) || !in_array($resource->getId(), $this->smLinks['p2l'][$canvas->getId()])) {
            $this->smLinks['p2l'][$canvas->getId()][] = $resource->getId();
        }
    }

    /**
     * @see AbstractDocument::getFullText()
     */
    //TODO: rewrite it to get full OCR
    public function getFullText(string $id): string
    {
        $rawText = '';
        // Get text from raw text array if available.
        if (!empty($this->rawTextArray[$id])) {
            return $this->rawTextArray[$id];
        }
        $this->ensureHasFulltextIsSet();
        if ($this->hasFulltext) {
            // Load physical structure ...
            $this->magicGetPhysicalStructure();
            // ... and extension configuration.
            $useGroups = $this->useGroupsConfiguration->getFulltext();

            $physicalStructureNode = $this->physicalStructureInfo[$id];
            if (!empty($physicalStructureNode)) {
                while ($useGroup = array_shift($useGroups)) {
                    if (!empty($physicalStructureNode['files'][$useGroup])) {
                        $rawText = GeneralUtility::makeInstance(FullTextReader::class, $this->formats)->getFromXml(
                            $id,
                            [$useGroup => $this->getFileLocation($physicalStructureNode['files'][$useGroup])],
                            $physicalStructureNode
                        );
                        break;
                    }
                }
                if ($this->getIndexAnnotations() == 1) {
                    /** @var IiifResourceInterface $iiifResource */
                    $iiifResource = $this->iiif->getContainedResourceById($id);
                    // Get annotation containers
                    $annotationContainerIds = $physicalStructureNode['annotationContainers'];
                    if (!empty($annotationContainerIds)) {
                        $annotationTexts = $this->getAnnotationTexts($annotationContainerIds, $iiifResource->getId());
                        $rawText .= implode(' ', $annotationTexts);
                    }
                }
            } else {
                $this->logger->warning('Invalid structure resource @id "' . $id . '"');
                return $rawText;
            }
            $this->rawTextArray[$id] = $rawText;
        }
        return $rawText;
    }

    /**
     * @see AbstractDocument::getToplevelId()
     */
    public function getToplevelId(): string
    {
        if (empty($this->toplevelId)) {
            if (isset($this->iiif)) {
                $this->toplevelId = $this->iiif->getId();
            }
        }
        return $this->toplevelId;
    }

    /**
     * Returns the underlying IiifResourceInterface.
     *
     * @access public
     *
     * @api
     *
     * @return IiifResourceInterface|null
     */
    public function getIiif(): ?IiifResourceInterface
    {
        if ($this->iiif !== null) {
            return clone $this->iiif;
        }
        return null;
    }

    /**
     * @see AbstractDocument::init()
     */
    protected function init(string $location, array $settings = []): void
    {
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(IiifManifest::class);
        $this->metadataRepository = GeneralUtility::makeInstance(MetadataRepository::class);
        $this->metadataRepository->useStoragePid($this->configPid);
    }

    /**
     * @see AbstractDocument::prepareMetadataArray()
     */
    protected function prepareMetadataArray(): void
    {
        $id = $this->iiif->getId();
        $this->metadataArray[$id] = $this->getMetadata($id);
    }

    /**
     * @see AbstractDocument::setPreloadedDocument()
     */
    protected function setPreloadedDocument($preloadedDocument): bool
    {
        if ($preloadedDocument instanceof ManifestInterface) {
            $this->iiif = $preloadedDocument;
            return true;
        }
        $this->logger->error('Could not set preloaded IIIF file');
        return false;
    }

    /**
     * @see AbstractDocument::ensureHasFulltextIsSet()
     */
    protected function ensureHasFulltextIsSet(): void
    {
        /*
         *  TODO Check annotations and annotation lists of canvas for ALTO documents.
         *  Example:
         *  https://digi.ub.uni-heidelberg.de/diglit/iiif/hirsch_hamburg1933_04_25/manifest.json links
         *  https://digi.ub.uni-heidelberg.de/diglit/iiif/hirsch_hamburg1933_04_25/list/0001.json
         */
        if (!$this->hasFulltextSet && $this->iiif instanceof ManifestInterface) {
            $manifest = $this->iiif;
            $canvases = $manifest->getDefaultCanvases();
            foreach ($canvases as $canvas) {
                if ($this->canvasHasAlto($canvas) || $this->canvasHasTextAnnotations($canvas)) {
                    $this->hasFulltextSet = true;
                    $this->hasFulltext = true;
                    return;
                }
            }
            $this->hasFulltextSet = true;
        }
    }

    /**
     * Check whether a canvas links to ALTO fulltext (seeAlso entries).
     *
     * @access private
     *
     * @param CanvasInterface $canvas
     *
     * @return bool
     */
    private function canvasHasAlto(CanvasInterface $canvas): bool
    {
        if (!empty($canvas->getSeeAlsoUrlsForFormat("application/alto+xml"))) {
            return true;
        }

        if (!empty($canvas->getSeeAlsoUrlsForProfile("http://www.loc.gov/standards/alto/"))) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a canvas contains suitable text/plain annotations.
     *
     * @access private
     *
     * @param CanvasInterface $canvas
     *
     * @return bool
     */
    private function canvasHasTextAnnotations(CanvasInterface $canvas): bool
    {
        $annotationContainers = $canvas->getPossibleTextAnnotationContainers(Motivation::PAINTING);
        if ($this->getIndexAnnotations() != 1 || empty($annotationContainers)) {
            return false;
        }

        foreach ($annotationContainers as $annotationContainer) {
            $textAnnotations = $annotationContainer->getTextAnnotations(Motivation::PAINTING);
            if ($textAnnotations != null) {
                foreach ($textAnnotations as $annotation) {
                    $body = $annotation->getBody();
                    if (
                        $body != null &&
                        $body->getFormat() == "text/plain" &&
                        $body->getChars() != null
                    ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Get annotation texts.
     *
     * @access private
     *
     * @param mixed[] $annotationContainerIds
     * @param string $iiifId
     *
     * @return string[]
     */
    private function getAnnotationTexts(array $annotationContainerIds, string $iiifId): array
    {
        $annotationTexts = [];
        foreach ($annotationContainerIds as $annotationListId) {
            /** @var AnnotationContainerInterface $annotationContainer */
            $annotationContainer = $this->iiif->getContainedResourceById($annotationListId);
            foreach ($annotationContainer->getTextAnnotations(Motivation::PAINTING) as $annotation) {
                $body = $annotation->getBody();
                if (
                    $annotation->getTargetResourceId() == $iiifId &&
                    $body != null && $body->getChars() != null
                ) {
                    $annotationTexts[] = $body->getChars();
                }
            }
        }
        return $annotationTexts;
    }

    /**
     * Get index annotations setting from extension configuration.
     *
     * @access private
     *
     * @return int value 0 or 1
     */
    private function getIndexAnnotations(): int
    {
        return (int) GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::$extKey, 'iiif')['indexAnnotations'];
    }

    /**
     * Set files used for download (PDF).
     *
     * @access private
     *
     * @param string $iiifId
     * @param IiifResourceInterface $iiif
     *
     * @return void
     */
    private function setFileUseDownload(string $iiifId, $iiif): void
    {
        $useGroups = $this->useGroupsConfiguration->getDownloadFile();

        if (!empty($useGroups)) {
            $docPdfRendering = $iiif->getRenderingUrlsForFormat('application/pdf');
            if (!empty($docPdfRendering)) {
                $this->physicalStructureInfo[$iiifId]['files'][$useGroups[0]] = $docPdfRendering[0];
            }
        }
    }

    /**
     * Set files used for full text (ALTO).
     *
     * @access private
     *
     * @param string $iiifId
     * @param IiifResourceInterface $iiif
     *
     * @return void
     */
    private function setFileUseFulltext(string $iiifId, $iiif): void
    {
        $useGroups = $this->useGroupsConfiguration->getFulltext();

        if (!empty($useGroups)) {
            $alto = $iiif->getSeeAlsoUrlsForFormat('application/alto+xml');
            if (empty($alto)) {
                $alto = $iiif->getSeeAlsoUrlsForProfile('http://www.loc.gov/standards/alto/', true);
            }
            if (!empty($alto)) {
                $this->mimeTypes[$alto[0]] = 'application/alto+xml';
                $this->physicalStructureInfo[$iiifId]['files'][$useGroups[0]] = $alto[0];
                $this->hasFulltext = true;
                $this->hasFulltextSet = true;
            }
        }
    }

    /**
     * This magic method is executed after the object is deserialized
     * @see __sleep()
     *
     * @access public
     *
     * @return void
     */
    public function __wakeup(): void
    {
        $resource = self::loadIiifResource($this->asJson);
        if ($resource instanceof ManifestInterface) {
            $this->asJson = '';
            $this->iiif = $resource;
            $this->init('');
        } else {
            $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(static::class);
            $this->logger->error('Could not load IIIF after deserialization');
        }
    }

    /**
     * @access public
     *
     * @return string[]
     */
    public function __sleep(): array
    {
        // TODO implement serialization in IIIF library
        $jsonArray = $this->iiif->getOriginalJsonArray();
        $this->asJson = json_encode($jsonArray) ?: '';
        return ['configPid', 'recordId', 'parentId', 'useGroupsConfiguration', 'asJson'];
    }

    // magic methods inherited from AbstractDocument

    /**
     * @see AbstractDocument::magicGetPhysicalStructure()
     */
    protected function magicGetPhysicalStructure(): array
    {
        if ($this->physicalStructureLoaded) {
            return $this->physicalStructure;
        }

        if (!($this->iiif instanceof ManifestInterface)) {
            return [];
        }

        $iiifId = $this->iiif->getId();
        $this->initializeManifestStructure($iiifId);

        $this->setFileUseDownload($iiifId, $this->iiif);
        $this->setFileUseFulltext($iiifId, $this->iiif);

        $canvases = $this->iiif->getDefaultCanvases();
        if (!empty($canvases)) {
            $elements = [];
            $canvasOrder = 0;

            $fileUseThumbs = $this->useGroupsConfiguration->getThumbnail();
            // An IIIF canvas has a single image, which is used for display
            // as well as for download.
            $fileUses = array_merge(
                $this->useGroupsConfiguration->getDisplayImage(),
                $this->useGroupsConfiguration->getDownloadImage()
            );
            $fileUses = array_values(array_unique($fileUses));

            foreach ($canvases as $canvas) {
                $canvasOrder++;
                $canvasId = $canvas->getId();
                $elements[$canvasOrder] = $canvasId;

                $this->processCanvas($iiifId, $canvasId, $canvas, $fileUseThumbs, $fileUses);
            }

            $this->numPages = $canvasOrder;
            array_unshift($elements, $iiifId);
            $this->physicalStructure = $elements;
        }

        $this->physicalStructureLoaded = true;
        return $this->physicalStructure;
    }

    /**
     * @see AbstractDocument::magicGetSmLinks()
     */
    protected function magicGetSmLinks(): array
    {
        if (!$this->smLinksLoaded && $this->iiif instanceof ManifestInterface) {
            $canvases = $this->iiif->getDefaultCanvases();
            if (!empty($canvases)) {
                foreach ($canvases as $canvas) {
                    $this->smLinkCanvasToResource($canvas, $this->iiif);
                }
            }
            $structures = $this->iiif->getStructures();
            if (!empty($structures)) {
                foreach ($structures as $range) {
                    $this->smLinkRangeCanvasesRecursively($range);
                }
            }
            $this->smLinksLoaded = true;
        }
        return $this->smLinks;
    }

    /**
     * @see AbstractDocument::magicGetThumbnail()
     */
    protected function magicGetThumbnail(): string
    {
        return $this->iiif->getThumbnailUrl();
    }
}
