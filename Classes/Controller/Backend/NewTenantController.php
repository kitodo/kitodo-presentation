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

namespace Kitodo\Dlf\Controller\Backend;

use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Common\Solr\Solr;
use Kitodo\Dlf\Configuration\YamlConfigurationProvider;
use Kitodo\Dlf\Controller\AbstractController;
use Kitodo\Dlf\Domain\Model\Format;
use Kitodo\Dlf\Domain\Model\Metadata;
use Kitodo\Dlf\Domain\Model\SolrCore;
use Kitodo\Dlf\Domain\Model\Structure;
use Kitodo\Dlf\Domain\Repository\FormatRepository;
use Kitodo\Dlf\Domain\Repository\MetadataRepository;
use Kitodo\Dlf\Domain\Repository\SolrCoreRepository;
use Kitodo\Dlf\Domain\Repository\StructureRepository;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LocalizationFactory;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Controller class for the backend module 'New Tenant'.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class NewTenantController extends AbstractController
{
    /**
     * @access protected
     * @var int
     */
    protected int $pid;

    /**
     * @access protected
     * @var mixed[]
     */
    protected array $pageInfo;

    /**
     * @access protected
     * @var mixed[] All configured site languages
     */
    protected array $siteLanguages;

    /**
     * @access protected
     * @var LocalizationFactory Language factory to get language key/values by our own.
     */
    protected LocalizationFactory $languageFactory;

    /**
     * @access protected
     * @var FormatRepository
     */
    protected FormatRepository $formatRepository;

    /**
     * @access public
     *
     * @param FormatRepository $formatRepository
     *
     * @return void
     */
    public function injectFormatRepository(FormatRepository $formatRepository): void
    {
        $this->formatRepository = $formatRepository;
    }

    /**
     * @access protected
     * @var MetadataRepository
     */
    protected MetadataRepository $metadataRepository;

    /**
     * @access public
     *
     * @param MetadataRepository $metadataRepository
     *
     * @return void
     */
    public function injectMetadataRepository(MetadataRepository $metadataRepository): void
    {
        $this->metadataRepository = $metadataRepository;
    }

    /**
     * @access protected
     * @var StructureRepository
     */
    protected StructureRepository $structureRepository;

    /**
     * @access public
     *
     * @param StructureRepository $structureRepository
     *
     * @return void
     */
    public function injectStructureRepository(StructureRepository $structureRepository): void
    {
        $this->structureRepository = $structureRepository;
    }

    /**
     * @access protected
     * @var SolrCoreRepository
     */
    protected SolrCoreRepository $solrCoreRepository;

    /**
     * @access public
     *
     * @param SolrCoreRepository $solrCoreRepository
     *
     * @return void
     */
    public function injectSolrCoreRepository(SolrCoreRepository $solrCoreRepository): void
    {
        $this->solrCoreRepository = $solrCoreRepository;
    }

    protected TcaSchemaFactory $tcaSchemaFactory;

    public function injectTcaSchemaFactory(TcaSchemaFactory $tcaSchemaFactory): void
    {
        $this->tcaSchemaFactory = $tcaSchemaFactory;
    }

    /**
     * Returns a response object with either the given html string or the current rendered view as content.
     *
     * @access protected
     *
     * @param bool $isError whether to render the non-error or error template
     *
     * @param mixed[] $extraData extra view data used to render the template (in addition to $viewData of AbstractController)
     *
     * @return ResponseInterface the response
     */
    protected function templateResponse(bool $isError, array $extraData): ResponseInterface
    {
        $flashMessageService = GeneralUtility::makeInstance(FlashMessageService::class);
        $messageQueue = $flashMessageService->getMessageQueueByIdentifier();

        $moduleTemplateFactory = GeneralUtility::makeInstance(ModuleTemplateFactory::class);
        $moduleTemplate = $moduleTemplateFactory->create($this->request);
        $this->view->assignMultiple(
            [
                'requestData' => $this->requestData,
                'uniqueId' => $this->uniqueId
            ]
        );
        $moduleTemplate->assignMultiple($extraData);
        $moduleTemplate->setFlashMessageQueue($messageQueue);
        $template = $isError ? 'Backend/NewTenant/Error' : 'Backend/NewTenant/Index';
        return $moduleTemplate->renderResponse($template);
    }

    /**
     * Initialization for all actions
     *
     * @access protected
     *
     * @return void
     */
    protected function initializeAction(): void
    {
        $this->pid = (int) ($this->request->getQueryParams()['id'] ?? 0);

        $this->formatRepository->useStoragePid($this->pid);
        $this->metadataRepository->useStoragePid($this->pid);
        $this->solrCoreRepository->useStoragePid($this->pid);
        $this->structureRepository->useStoragePid($this->pid);

        $this->languageFactory = GeneralUtility::makeInstance(LocalizationFactory::class);

        try {
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($this->pid);
        } catch (SiteNotFoundException $e) {
            $site = new NullSite();
        }
        $this->siteLanguages = $site->getLanguages();
    }

    /**
     * Action adding formats records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addFormatAction(): ResponseInterface
    {
        // Include formats definition file.
        $formatRecords = $this->getRecords('format');

        $doPersist = false;

        foreach ($formatRecords as $type => $values) {
            // if default format record is not found, add it to the repository
            if ($this->formatRepository->findOneBy(['type' => $type]) === null) {
                $newRecord = GeneralUtility::makeInstance(Format::class);
                $newRecord->setType($type);
                $newRecord->setRoot($values['root']);
                $newRecord->setNamespace($values['namespace']);
                $newRecord->setClass($values['class']);
                $this->formatRepository->add($newRecord);

                $doPersist = true;
            }
        }

        // We must persist here, if we changed anything.
        if ($doPersist === true) {
            $this->formatRepository->persistAll();
        }

        return $this->redirect('index');
    }

    /**
     * Action adding metadata records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addMetadataAction(): ResponseInterface
    {
        return $this->addMetadataRecords(false);
    }

    /**
     * Action adding missing metadata records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addMissingMetadataAction(): ResponseInterface
    {
        return $this->addMetadataRecords(true);
    }

    /**
     * Add metadata records, optionally skipping records that already exist.
     *
     * @param bool $onlyMissing
     *
     * @return ResponseInterface
     */
    private function addMetadataRecords(bool $onlyMissing): ResponseInterface
    {
        // Include metadata definition file.
        $metadataRecords = $this->getRecords('metadata');

        // load language file in own array
        $metadataLabels = $this->languageFactory->getParsedData('EXT:dlf/Resources/Private/Language/locallang_metadata.xlf', $this->siteLanguages[0]->getLocale()->getLanguageCode());

        $insertedFormats = $this->formatRepository->findAll();

        $availableFormats = [];
        /** @var Format $insertedFormat */
        foreach ($insertedFormats as $insertedFormat) {
            $availableFormats[$insertedFormat->getRoot()] = $insertedFormat->getUid();
        }

        $defaultWrap = $this->tcaSchemaFactory->get('tx_dlf_metadata')->getField('wrap')->getConfiguration()['default'];

        $data = [];
        foreach ($metadataRecords as $indexName => $values) {
            if ($onlyMissing && $this->metadataRepository->findOneBy(['indexName' => $indexName]) !== null) {
                continue;
            }

            $formatIds = [];

            foreach ($values['format'] as $format) {
                $format['encoded'] = $availableFormats[$format['format_root']];
                unset($format['format_root']);
                $formatIds[] = uniqid('NEW');
                $data['tx_dlf_metadataformat'][end($formatIds)] = $format;
                $data['tx_dlf_metadataformat'][end($formatIds)]['pid'] = $this->pid;
            }

            $data['tx_dlf_metadata'][uniqid('NEW')] = [
                'pid' => $this->pid,
                'label' => $this->getLLL('metadata.' . $indexName, $this->siteLanguages[0]->getLocale()->getLanguageCode(), $metadataLabels),
                'index_name' => $indexName,
                'format' => implode(',', $formatIds),
                'default_value' => $values['default_value'],
                'wrap' => !empty($values['wrap']) ? $values['wrap'] : $defaultWrap,
                'index_tokenized' => $values['index_tokenized'],
                'index_stored' => $values['index_stored'],
                'index_indexed' => $values['index_indexed'],
                'index_boost' => $values['index_boost'],
                'is_sortable' => $values['is_sortable'],
                'is_facet' => $values['is_facet'],
                'is_listed' => $values['is_listed'],
                'index_autocomplete' => $values['index_autocomplete'],
            ];
        }

        $metadataIds = Helper::processDatabaseAsAdmin($data, [], true);

        $insertedMetadata = [];
        foreach ($metadataIds as $id => $uid) {
            /** @var Metadata $metadata */
            $metadata = $this->metadataRepository->findByUid($uid);
            // id array contains also ids of formats
            if ($metadata != null) {
                $insertedMetadata[$uid] = $metadata->getIndexName();
            }
        }

        foreach ($this->siteLanguages as $siteLanguage) {
            if ($siteLanguage->getLanguageId() === 0) {
                // skip default language
                continue;
            }

            $translateData = [];
            foreach ($insertedMetadata as $id => $indexName) {
                $translateData['tx_dlf_metadata'][uniqid('NEW')] = [
                    'pid' => $this->pid,
                    'sys_language_uid' => $siteLanguage->getLanguageId(),
                    'l18n_parent' => $id,
                    'label' => $this->getLLL('metadata.' . $indexName, $siteLanguage->getLocale()->getLanguageCode(), $metadataLabels),
                ];
            }

            Helper::processDatabaseAsAdmin($translateData);
        }

        return $this->redirect('index');
    }

    /**
     * Action adding Solr core records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addSolrCoreAction(): ResponseInterface
    {
        $doPersist = false;

        // load language file in own array
        $beLabels = $this->languageFactory->getParsedData('EXT:dlf/Resources/Private/Language/locallang_be.xlf', $this->siteLanguages[0]->getLocale()->getLanguageCode());

        if ($this->solrCoreRepository->findAll()->getFirst() === null) {
            $newRecord = GeneralUtility::makeInstance(SolrCore::class);
            $newRecord->setLabel($this->getLLL('flexform.solrcore', $this->siteLanguages[0]->getLocale()->getLanguageCode(), $beLabels). ' (PID ' . $this->pid . ')');
            $indexName = Solr::createCore('');
            if (!empty($indexName)) {
                $newRecord->setIndexName($indexName);

                $this->solrCoreRepository->add($newRecord);

                $doPersist = true;
            }
        }

        // We must persist here, if we changed anything.
        if ($doPersist === true) {
            $this->solrCoreRepository->persistAll();
        }

        return $this->redirect('index');
    }

    /**
     * Action adding structure records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addStructureAction(): ResponseInterface
    {
        return $this->addStructureRecords(false);
    }

    /**
     * Action adding missing structure records
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addMissingStructureAction(): ResponseInterface
    {
        return $this->addStructureRecords(true);
    }

    /**
     * Add structure records, optionally skipping records that already exist.
     *
     * @param bool $onlyMissing
     *
     * @return ResponseInterface
     */
    private function addStructureRecords(bool $onlyMissing): ResponseInterface
    {
        // Include structure definition file.
        $structureRecords = $this->getRecords('structure');

        // load language file in own array
        $structureLabels = $this->languageFactory->getParsedData('EXT:dlf/Resources/Private/Language/locallang_structure.xlf', $this->siteLanguages[0]->getLocale()->getLanguageCode());

        $data = [];
        foreach ($structureRecords as $indexName => $values) {
            if ($onlyMissing && $this->structureRepository->findOneBy(['indexName' => $indexName]) !== null) {
                continue;
            }

            $data['tx_dlf_structures'][uniqid('NEW')] = [
                'pid' => $this->pid,
                'toplevel' => $values['toplevel'],
                'label' => $this->getLLL('structure.' . $indexName, $this->siteLanguages[0]->getLocale()->getLanguageCode(), $structureLabels),
                'index_name' => $indexName,
                'oai_name' => $values['oai_name'],
                'thumbnail' => 0,
            ];
        }
        $structureIds = Helper::processDatabaseAsAdmin($data, [], true);

        $insertedStructures = [];
        foreach ($structureIds as $id => $uid) {
            /** @var Structure $structure */
            $structure = $this->structureRepository->findByUid($uid);
            $insertedStructures[$uid] = $structure->getIndexName();
        }

        foreach ($this->siteLanguages as $siteLanguage) {
            if ($siteLanguage->getLanguageId() === 0) {
                // skip default language
                continue;
            }

            $translateData = [];
            foreach ($insertedStructures as $id => $indexName) {
                $translateData['tx_dlf_structures'][uniqid('NEW')] = [
                    'pid' => $this->pid,
                    'sys_language_uid' => $siteLanguage->getLanguageId(),
                    'l18n_parent' => $id,
                    'label' => $this->getLLL('structure.' . $indexName, $siteLanguage->getLocale()->getLanguageCode(), $structureLabels),
                ];
            }

            Helper::processDatabaseAsAdmin($translateData);
        }

        return $this->redirect('index');
    }

    /**
     * Main function of the module
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function indexAction(): ResponseInterface
    {
        $recordInfos = [];

        $this->pageInfo = BackendUtility::readPageAccess($this->pid, $GLOBALS['BE_USER']->getPagePermsClause(1)) ?: [];

        if (!isset($this->pageInfo['doktype']) || $this->pageInfo['doktype'] != 254) {
            return $this->redirect('error');
        }

        $formatRecords = $this->getRecords('format');
        $recordInfos['formats']['numCurrent'] = $this->formatRepository->countAll();
        $recordInfos['formats']['numDefault'] = count($formatRecords);

        $structureRecords = $this->getRecords('structure');
        $recordInfos['structures']['numCurrent'] = $this->structureRepository->countAll();
        $recordInfos['structures']['numDefault'] = count($structureRecords);

        $metadataRecords = $this->getRecords('metadata');
        $recordInfos['metadata']['numCurrent'] = $this->metadataRepository->countAll();
        $recordInfos['metadata']['numDefault'] = count($metadataRecords);

        $recordInfos['solrcore']['numCurrent'] = $this->solrCoreRepository->countAll();

        $viewData = ['recordInfos' => $recordInfos];

        return $this->templateResponse(false, $viewData);
    }

    /**
     * Error function - there is nothing to do at the moment.
     *
     * @access public
     *
     * @return ResponseInterface
     */
    public function errorAction(): ResponseInterface
    {
        return $this->templateResponse(true, []);
    }

    /**
     * Get language label for given key and language.
     *
     * @access private
     *
     * @param string $index
     * @param string $lang
     * @param mixed[] $langArray
     *
     * @return string
     */
    private function getLLL(string $index, string $lang, array $langArray): string
    {
        if (isset($langArray[$index]) && is_string($langArray[$index])) {
            // Typo3 v14 langArray is structured as [$index] => "translation"
            return $langArray[$index];
        } elseif (isset($langArray[$lang][$index][0]['target'])) {
            // $langArray[$lang] seems to be empty in Typo3 v13
            return $langArray[$lang][$index][0]['target'];
        } elseif (isset($langArray['default'][$index][0]['target'])) {
            // Typo3 v13 langArray is structured as ["default"] => [$index] => [0] => ["target"] => "translation
            return $langArray['default'][$index][0]['target'];
        } else {
            return 'Missing translation for ' . $index;
        }
    }

    /**
     * Get records from file for given record type.
     *
     * @access private
     *
     * @param string $recordType
     *
     * @return mixed[]
     */
    private function getRecords(string $recordType): array
    {
        return GeneralUtility::makeInstance(YamlConfigurationProvider::class)->getTenantConfiguration($recordType);
    }
}
