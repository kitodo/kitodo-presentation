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

namespace Kitodo\Dlf\Domain\Repository;

use Kitodo\Dlf\Common\AbstractDocument;
use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Common\Solr\SolrSearch;
use Kitodo\Dlf\Domain\Model\Collection;
use Kitodo\Dlf\Domain\Model\Document;
use Kitodo\Dlf\Domain\Model\Metadata;
use Kitodo\Dlf\Domain\Model\Structure;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;

/**
 * Document repository.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 *
 * @method array<Document>|QueryResultInterface<int, Document> findAll() Get all documents
 * @method Document|null findByUid(int $uid) Get a document by its UID
 * @method Document|null findOneBy(array<string,int|string> $criteria) Get a document by criteria
 *
 * @extends AbstractRepository<Document>
 */
class DocumentRepository extends AbstractRepository
{
    /**
     * @access protected
     * @var mixed[] The controller settings passed to the repository for some special actions.
     */
    protected array $settings;

    /**
     * Find one document by given parameters
     *
     * GET parameters may be:
     *
     * - 'id': the uid of the document
     * - 'location': the URL of the location of the XML file
     * - 'recordId': the record_id of the document
     *
     * Currently used by EXT:slub_digitalcollections
     *
     * @access public
     *
     * @param array<string, mixed> $parameters
     *
     * @return Document|null
     */
    public function findOneByParameters(array $parameters): ?Document
    {
        $doc = null;
        $document = null;
        // Whether the document was looked up in the database by its UID or
        // record identifier, so that its location is a stored one.
        $isStoredDocument = false;

        if (isset($parameters['id']) && MathUtility::canBeInterpretedAsInteger($parameters['id'])) {

            $document = $this->findByUid((int) $parameters['id']);
            $isStoredDocument = true;

        } elseif (isset($parameters['recordId'])) {

            $document = $this->findOneBy(['recordId' => $parameters['recordId']]);
            $isStoredDocument = true;

        } elseif (isset($parameters['location']) && GeneralUtility::isValidUrl($parameters['location'])) {

            $doc = AbstractDocument::getInstance($parameters['location']);

            if ($doc !== null && $doc->recordId) {
                $document = $this->findOneBy(['recordId' => $doc->recordId]);
            }

            if ($document === null) {
                // create new (dummy) Document object
                $document = GeneralUtility::makeInstance(Document::class);
                $document->setLocation($parameters['location']);
            }

        }

        // Only the location of a stored document is trusted. A location that
        // was given as a parameter has already been tried above as an
        // untrusted location, and must not be fetched again as a trusted one
        // if that failed or was refused: otherwise the host check, which
        // prevents server-side request forgery, could be bypassed.
        if ($document !== null && $doc === null && $isStoredDocument) {
            $doc = AbstractDocument::getInstance($document->getLocation(), isTrustedLocation: true);
        }

        if ($doc !== null) {
            $document->setCurrentDocument($doc);
        }

        return $document;
    }

    /**
     * Find the oldest document
     *
     * @access public
     *
     * @return Document|null
     */
    public function findOldestDocument(): ?Document
    {
        $query = $this->createQuery();

        $query->setOrderings(['tstamp' => QueryInterface::ORDER_ASCENDING]);
        $query->setLimit(1);

        $this->debugQuery($query);

        /** @var Document $document */
        $document = $query->execute()->getFirst();
        return $document;
    }

    /**
     * @access public
     *
     * @param int|null $partOf
     * @param Structure $structure
     *
     * @return array<Document>|QueryResultInterface<int, Document>
     */
    public function getChildrenOfYearAnchor(?int $partOf, Structure $structure): array|QueryResultInterface
    {
        $query = $this->createQuery();

        $query->matching($query->equals('structure', $structure));
        $query->matching($query->equals('partof', $partOf));

        $query->setOrderings(
            [
            'mets_orderlabel' => QueryInterface::ORDER_ASCENDING
            ]
        );

        $this->debugQuery($query);

        return $query->execute();
    }

    /**
     * Finds all documents for the given settings
     *
     * @access public
     *
     * @param array<string, mixed> $settings
     *
     * @return array<Document>|QueryResultInterface<int, Document>
     */
    public function findDocumentsBySettings(array $settings = []): array|QueryResultInterface
    {
        $query = $this->createQuery();

        $constraints = [];

        if ($settings['documentSets'] ?? false) {
            $constraints[] = $query->in('uid', GeneralUtility::intExplode(',', ((string) $settings['documentSets'])));
        }

        if (isset($settings['excludeOther']) && (int) $settings['excludeOther'] === 0) {
            $query->getQuerySettings()->setRespectStoragePage(false);
        }

        if (count($constraints)) {
            $query->matching(
                $query->logicalAnd(...$constraints)
            );
        }

        $this->debugQuery($query);

        return $query->execute();
    }

    /**
     * Finds all documents for the given collections and conditions
     *
     * @access public
     *
     * @param mixed[] $collections
     * @param int $limit
     * @param int $offset
     *
     * @return array<Document>|QueryResultInterface<int, Document>
     */
    public function findAllByCollectionsLimited(array $collections, int $limit = 50, int $offset = 0): array|QueryResultInterface
    {
        $query = $this->createQuery();

        // order by start_date -> start_time...
        $query->setOrderings(
            ['tstamp' => QueryInterface::ORDER_DESCENDING]
        );

        $constraints = [];
        if ($collections) {
            $constraints[] = $query->in('collections.uid', $collections);
        }

        if (count($constraints)) {
            $query->matching(
                $query->logicalAnd(...$constraints)
            );
        }

        if ($limit > 0) {
            $query->setLimit($limit);
            $query->setOffset($offset);
        }

        $this->debugQuery($query);

        return $query->execute();
    }

    /**
     * Finds all documents for the given range.
     *
     * @access public
     *
     * @param int $limit
     * @param int $offset
     *
     * @return array<Document>|QueryResultInterface<int, Document>
     */
    public function findAllInRange(int $limit = 50, int $offset = 0): array|QueryResultInterface
    {
        $query = $this->createQuery();

        $query->setOrderings(
            ['uid' => QueryInterface::ORDER_ASCENDING]
        );

        if ($limit > 0) {
            $query->setLimit($limit);
            $query->setOffset($offset);
        }

        $this->debugQuery($query);

        return $query->execute();
    }

    /**
     * Count the titles and volumes for statistics
     *
     * Volumes are documents that are both
     *  a) "leaf" elements i.e. partof != 0
     *  b) "root" elements that are not referenced by other documents ("root" elements that have no descendants)
     *
     * @access public
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, int>
     */
    public function getStatistics(array $settings): array
    {
        if (array_key_exists('collections', $settings) && !empty($settings['collections'])) {
            return $this->getStatisticsForSelectedCollections($settings);
        } else {
            return $this->getStatisticsForAllCollections($settings);
        }
    }

    /**
     * Count the documents for selected collections.
     *
     * @access private
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, int>
     */
    private function getStatisticsForSelectedCollections(array $settings): array
    {
        // Include only selected collections.
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $countTitles = $queryBuilder
            ->count('tx_dlf_documents.uid')
            ->from('tx_dlf_documents')
            ->innerJoin(
                'tx_dlf_documents',
                'tx_dlf_relations',
                'tx_dlf_relations_joins',
                $queryBuilder->expr()->eq(
                    'tx_dlf_relations_joins.uid_local',
                    'tx_dlf_documents.uid'
                )
            )
            ->innerJoin(
                'tx_dlf_relations_joins',
                'tx_dlf_collections',
                'tx_dlf_collections_join',
                $queryBuilder->expr()->eq(
                    'tx_dlf_relations_joins.uid_foreign',
                    'tx_dlf_collections_join.uid'
                )
            )
            ->where(
                $queryBuilder->expr()->eq('tx_dlf_documents.pid', (int) $settings['storagePid']),
                $queryBuilder->expr()->eq('tx_dlf_collections_join.pid', (int) $settings['storagePid']),
                $queryBuilder->expr()->eq('tx_dlf_documents.partof', 0),
                $queryBuilder->expr()->in('tx_dlf_collections_join.uid', $queryBuilder->createNamedParameter(GeneralUtility::intExplode(',', $settings['collections']), Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('tx_dlf_relations_joins.ident', $queryBuilder->createNamedParameter('docs_colls'))
            )
            ->executeQuery()
            ->fetchFirstColumn();

        $this->debugQueryBuilder($queryBuilder);

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');
        $subQueryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $subQuery = $subQueryBuilder
            ->select('tx_dlf_documents.partof')
            ->from('tx_dlf_documents')
            ->where(
                $subQueryBuilder->expr()->neq('tx_dlf_documents.partof', 0)
            )
            ->groupBy('tx_dlf_documents.partof')
            ->getSQL();

        $countVolumes = $queryBuilder
            ->count('tx_dlf_documents.uid')
            ->from('tx_dlf_documents')
            ->innerJoin(
                'tx_dlf_documents',
                'tx_dlf_relations',
                'tx_dlf_relations_joins',
                $queryBuilder->expr()->eq(
                    'tx_dlf_relations_joins.uid_local',
                    'tx_dlf_documents.uid'
                )
            )
            ->innerJoin(
                'tx_dlf_relations_joins',
                'tx_dlf_collections',
                'tx_dlf_collections_join',
                $queryBuilder->expr()->eq(
                    'tx_dlf_relations_joins.uid_foreign',
                    'tx_dlf_collections_join.uid'
                )
            )
            ->where(
                $queryBuilder->expr()->eq('tx_dlf_documents.pid', (int) $settings['storagePid']),
                $queryBuilder->expr()->eq('tx_dlf_collections_join.pid', (int) $settings['storagePid']),
                $queryBuilder->expr()->notIn('tx_dlf_documents.uid', $subQuery),
                $queryBuilder->expr()->in('tx_dlf_collections_join.uid', $queryBuilder->createNamedParameter(GeneralUtility::intExplode(',', $settings['collections']), Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('tx_dlf_relations_joins.ident', $queryBuilder->createNamedParameter('docs_colls'))
            )
            ->executeQuery()
            ->fetchFirstColumn();

        $this->debugQueryBuilder($queryBuilder);
        $this->debugQueryBuilder($subQueryBuilder);

        return ['titles' => $countTitles[0] ?? 0, 'volumes' => $countVolumes[0] ?? 0];
    }

    /**
     * Count documents for all collections.
     *
     * @access private
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, int>
     */
    private function getStatisticsForAllCollections(array $settings): array
    {
        $countTitles = $this->count(['partof' => 0]);

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');
        $subQueryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $subQuery = $subQueryBuilder
            ->select('partof')
            ->from('tx_dlf_documents')
            ->where(
                $subQueryBuilder->expr()->neq('partof', 0)
            )
            ->groupBy('partof')
            ->getSQL();

        $countVolumes = $queryBuilder
            ->count('uid')
            ->from('tx_dlf_documents')
            ->where(
                $queryBuilder->expr()->eq('pid', (int) $settings['storagePid']),
                $queryBuilder->expr()->notIn('uid', $subQuery)
            )
            ->executeQuery()
            ->fetchFirstColumn();

        $this->debugQueryBuilder($queryBuilder);
        $this->debugQueryBuilder($subQueryBuilder);

        return ['titles' => $countTitles, 'volumes' => $countVolumes[0] ?? 0];
    }

    /**
     * Build table of contents
     *
     * @access public
     *
     * @param int $uid
     * @param int $pid
     * @param array<string, mixed> $settings
     *
     * @return list<array<string,mixed>>
     */
    public function getTableOfContents(int $uid, int $pid, array $settings): array
    {
        // Build table of contents from database.
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $excludeOtherWhere = '';
        if ($settings['excludeOther'] ?? false) {
            $excludeOtherWhere = 'tx_dlf_documents.pid=' . (int) $settings['storagePid'];
        }
        // Check if there are any metadata to suggest.
        $queryBuilder
            ->select(
                'tx_dlf_documents.uid AS uid',
                'tx_dlf_documents.title AS title',
                'tx_dlf_documents.volume AS volume',
                'tx_dlf_documents.year AS year',
                'tx_dlf_documents.mets_label AS mets_label',
                'tx_dlf_documents.mets_orderlabel AS mets_orderlabel',
                'tx_dlf_structures_join.index_name AS type'
            )
            ->innerJoin(
                'tx_dlf_documents',
                'tx_dlf_structures',
                'tx_dlf_structures_join',
                $queryBuilder->expr()->eq(
                    'tx_dlf_structures_join.uid',
                    'tx_dlf_documents.structure'
                )
            )
            ->from('tx_dlf_documents')
            ->where(
                $queryBuilder->expr()->eq('tx_dlf_documents.partof', $uid),
                $queryBuilder->expr()->eq('tx_dlf_structures_join.pid', $pid),
                $excludeOtherWhere
            )
            ->getConcreteQueryBuilder()
            ->orderBy('cast(volume_sorting as UNSIGNED)', 'asc')
            ->addOrderBy('tx_dlf_documents.mets_orderlabel');

        $this->debugQueryBuilder($queryBuilder);

        try {
            return $queryBuilder->executeQuery()->fetchAllAssociative();
        } catch (\Exception $e) {
            $this->logger->warning('Could not fetch table of contents for document uid "' . $uid . '". Error: ' . $e->getMessage() . '.');
            return [];
        }
    }

    /**
     * Find one document by given settings and identifier
     *
     * @access public
     *
     * @param array<string, mixed> $settings
     * @param mixed[] $parameters
     *
     * @return array<string, mixed>|false The found document object
     */
    public function getOaiRecord(array $settings, array $parameters): array|false
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $select = 'tx_dlf_documents.uid AS uid, tx_dlf_documents.crdate AS crdate, tx_dlf_documents.tstamp AS tstamp, tx_dlf_documents.deleted AS deleted, tx_dlf_documents.hidden AS hidden, tx_dlf_documents.record_id AS record_id, tx_dlf_documents.document_format AS document_format, tx_dlf_documents.purl AS purl, tx_dlf_documents.urn AS urn, tx_dlf_documents.location AS location, GROUP_CONCAT(DISTINCT tx_dlf_collections_join.oai_name ORDER BY tx_dlf_collections_join.oai_name SEPARATOR " ") AS collections';

        $qb = $queryBuilder
            ->selectLiteral($select)
            ->from('tx_dlf_documents')
            ->innerJoin('tx_dlf_documents', 'tx_dlf_relations', 'tx_dlf_relations_join', 'tx_dlf_relations_join.uid_local = tx_dlf_documents.uid')
            ->innerJoin('tx_dlf_relations_join', 'tx_dlf_collections', 'tx_dlf_collections_join', 'tx_dlf_collections_join.uid = tx_dlf_relations_join.uid_foreign')
            ->where($queryBuilder->expr()->eq('tx_dlf_documents.record_id', $queryBuilder->createNamedParameter($parameters['identifier'])))
            ->andWhere($queryBuilder->expr()->eq('tx_dlf_relations_join.ident', $queryBuilder->createNamedParameter('docs_colls')))
            ->groupBy('tx_dlf_documents.uid');

        if (empty($settings['showUserDefined'])) {
            $qb->andWhere($queryBuilder->expr()->eq('tx_dlf_collections_join.fe_cruser_id', 0));
        }

        $qb->getConcreteQueryBuilder()->setMaxResults(1);

        $this->debugQueryBuilder($qb);

        try {
            return $qb->executeQuery()->fetchAssociative();
        } catch (\Exception $e) {
            $this->logger->warning('Could not fetch OAI record for identifier "' . $parameters['identifier'] . '". Error: ' . $e->getMessage() . '.');
            return false;
        }
    }

    /**
     * Finds all documents for the given settings
     *
     * @access public
     *
     * @param mixed[] $documentsToProcess
     *
     * @return list<array<string,mixed>> The found document objects as associative arrays
     */
    public function getOaiDocumentList(array $documentsToProcess): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_dlf_documents');

        $select = 'tx_dlf_documents.uid AS uid, tx_dlf_documents.crdate AS crdate, tx_dlf_documents.tstamp AS tstamp, tx_dlf_documents.deleted AS deleted, tx_dlf_documents.hidden AS hidden, tx_dlf_documents.record_id AS record_id, tx_dlf_documents.document_format AS document_format, tx_dlf_documents.purl AS purl, tx_dlf_documents.urn AS urn, tx_dlf_documents.location AS location, GROUP_CONCAT(DISTINCT tx_dlf_collections_join.oai_name ORDER BY tx_dlf_collections_join.oai_name SEPARATOR " ") AS collections';

        $qb = $queryBuilder
            ->selectLiteral($select)
            ->from('tx_dlf_documents')
            ->innerJoin('tx_dlf_documents', 'tx_dlf_relations', 'tx_dlf_relations_join', 'tx_dlf_relations_join.uid_local = tx_dlf_documents.uid')
            ->innerJoin('tx_dlf_relations_join', 'tx_dlf_collections', 'tx_dlf_collections_join', 'tx_dlf_collections_join.uid = tx_dlf_relations_join.uid_foreign')
            ->where($queryBuilder->expr()->in('tx_dlf_documents.uid', $queryBuilder->createNamedParameter($documentsToProcess, Connection::PARAM_INT_ARRAY)))
            ->andWhere($queryBuilder->expr()->eq('tx_dlf_relations_join.ident', $queryBuilder->createNamedParameter('docs_colls')))
            ->andWhere($queryBuilder->expr()->eq('tx_dlf_collections_join.deleted', 0))
            ->groupBy('tx_dlf_documents.uid');

        $this->debugQueryBuilder($qb);

        try {
            return $qb->executeQuery()->fetchAllAssociative();
        } catch (\Exception $e) {
            $this->logger->warning('Could not fetch OAI document list for documents "' . implode(',', $documentsToProcess) . '". Error: ' . $e->getMessage() . '.');
            return [];
        }
    }

    /**
     * Finds all documents with given uids
     *
     * @access public
     *
     * @param int[] $uids
     * @param bool $checkPartof Whether to also match $uids against partof.
     *
     * @return mixed[] The found document objects
     */
    public function findAllByUids(array $uids, bool $checkPartof = false): array
    {
        $query = $this->createQuery();

        $exprDocumentMatchesUid = $query->in('uid', $uids);
        if ($checkPartof) {
            $exprDocumentMatchesUid = $query->logicalOr(
                $query->in('uid', $uids),
                $query->in('partof', $uids)
            );
        }

        $query->matching($exprDocumentMatchesUid);
        $query->setOrderings([
            'volumeSorting' => QueryInterface::ORDER_ASCENDING,
            'metsOrderlabel' => QueryInterface::ORDER_ASCENDING
        ]);

        $result = $query->execute();

        $allDocuments = [];
        $documentStructures = Helper::getDocumentStructures($this->settings['storagePid']);

        /** @var Document $doc */
        foreach ($result as $doc) {
            $uid = $doc->getStructure()?->getUid();
            $resArray = [
                'uid' => $doc->getUid(),
                'title' => $doc->getTitle(),
                'structure' => $uid !== null ? ($documentStructures[$uid] ?? null) : null,
                'thumbnail' => $doc->getThumbnail(),
                'volumeSorting' => $doc->getVolumeSorting(),
                'metsOrderlabel' => $doc->getMetsOrderlabel(),
                'partOf' => $doc->getPartof()
            ];

            $allDocuments[$resArray['uid']] = $resArray;
        }

        return $allDocuments;
    }

    /**
     * @access public
     *
     * @param int[] $uids
     *
     * @return mixed[] The found document objects grouped by their parent uid
     */
    public function findChildrenOfEach(array $uids): array
    {
        $allDocuments = $this->findAllByUids($uids, true);

        $result = [];
        foreach ($allDocuments as $doc) {
            if ($doc['partOf']) {
                $result[$doc['partOf']][] = $doc;
            }
        }
        return $result;
    }

    /**
     * Find all documents with given collection from Solr
     *
     * @access public
     *
     * @param Collection $collection
     * @param array<string, mixed> $settings
     * @param mixed[] $searchParams
     * @param ?QueryResultInterface<int, Metadata> $listedMetadata
     * @param ?QueryResultInterface<int, Metadata> $indexedMetadata
     *
     * @return SolrSearch
     */
    public function findSolrByCollection(
        Collection $collection,
        array $settings,
        array $searchParams,
        ?QueryResultInterface $listedMetadata = null,
        ?QueryResultInterface $indexedMetadata = null
    ): SolrSearch {
        return $this->findSolr([$collection], $settings, $searchParams, $listedMetadata, $indexedMetadata);
    }

    /**
     * Find all documents with given collections from Solr
     *
     * @access public
     *
     * @param array<Collection>|QueryResultInterface<int, Collection> $collections
     * @param array<string, mixed> $settings
     * @param mixed[] $searchParams
     * @param ?QueryResultInterface<int, Metadata> $listedMetadata
     * @param ?QueryResultInterface<int, Metadata> $indexedMetadata
     *
     * @return SolrSearch
     */
    public function findSolrByCollections(
        array|QueryResultInterface $collections,
        array $settings,
        array $searchParams,
        ?QueryResultInterface $listedMetadata = null,
        ?QueryResultInterface $indexedMetadata = null
    ): SolrSearch {
        return $this->findSolr($collections, $settings, $searchParams, $listedMetadata, $indexedMetadata);
    }

    /**
     * Find all documents without given collection from Solr
     *
     * @access public
     *
     * @param array<string, mixed> $settings
     * @param mixed[] $searchParams
     * @param ?QueryResultInterface<int, Metadata> $listedMetadata
     * @param ?QueryResultInterface<int, Metadata> $indexedMetadata
     *
     * @return SolrSearch
     */
    public function findSolrWithoutCollection(
        array $settings,
        array $searchParams,
        ?QueryResultInterface $listedMetadata = null,
        ?QueryResultInterface $indexedMetadata = null
    ): SolrSearch {
        return $this->findSolr([], $settings, $searchParams, $listedMetadata, $indexedMetadata);
    }

    /**
     * Find all documents with from Solr
     *
     * @access private
     *
     * @param array<Collection>|QueryResultInterface<int, Collection> $collections
     * @param array<string, mixed> $settings
     * @param mixed[] $searchParams
     * @param ?QueryResultInterface<int, Metadata> $listedMetadata
     * @param ?QueryResultInterface<int, Metadata> $indexedMetadata
     *
     * @return SolrSearch
     */
    private function findSolr(
        array|QueryResultInterface $collections,
        array $settings,
        array $searchParams,
        ?QueryResultInterface $listedMetadata = null,
        ?QueryResultInterface $indexedMetadata = null
    ): SolrSearch {
        // set settings global inside this repository
        // (may be necessary when SolrSearch calls back)
        $this->settings = $settings;

        $search = new SolrSearch($this, $collections, $settings, $searchParams, $listedMetadata, $indexedMetadata);
        $search->prepare();
        return $search;
    }

    /**
     * Find the uid of the previous document relative to the current document uid.
     * Otherwise, backtrack the closest previous leaf node.
     *
     * @access public
     *
     * @param int $uid
     *
     * @return int|null
     */
    public function getPreviousDocumentUid(int $uid): ?int
    {
        $currentDocument = $this->findByUid($uid);
        if ($currentDocument) {
            $parentId = $currentDocument->getPartof();

            if ($parentId) {
                $currentVolume = $currentDocument->getVolumeSorting();

                $query = $this->createQuery();
                $query->matching(
                    $query->logicalAnd(
                        $query->equals('partof', $parentId),
                        $query->lessThan('volumeSorting', $currentVolume)
                    )
                );
                $query->setOrderings(['volumeSorting' => QueryInterface::ORDER_DESCENDING]);
                $query->setLimit(1);

                $this->debugQuery($query);

                /** @var Document|null $prevDocument */
                $prevDocument = $query->execute()->getFirst();

                if ($prevDocument !== null) {
                    return $prevDocument->getUid();
                }

                $previousDocumentId = $this->getPreviousDocumentUid($parentId);
                if ($previousDocumentId) {
                    return $this->getLastChild($previousDocumentId);
                }
            }
        }

        return null;
    }

    /**
     * Find the uid of the next document relative to the current document uid.
     * Otherwise, backtrack the closest next leaf node.
     *
     * @access public
     *
     * @param int $uid
     *
     * @return int|null
     */
    public function getNextDocumentUid(int $uid): ?int
    {
        $currentDocument = $this->findByUid($uid);
        if ($currentDocument) {
            $parentId = $currentDocument->getPartof();

            if ($parentId) {
                $currentVolume = $currentDocument->getVolumeSorting();

                $query = $this->createQuery();
                $query->matching(
                    $query->logicalAnd(
                        $query->equals('partof', $parentId),
                        $query->greaterThan('volumeSorting', $currentVolume)
                    )
                );
                $query->setOrderings(['volumeSorting' => QueryInterface::ORDER_ASCENDING]);
                $query->setLimit(1);

                $this->debugQuery($query);

                /** @var Document|null $nextDocument */
                $nextDocument = $query->execute()->getFirst();

                if ($nextDocument !== null) {
                    return $nextDocument->getUid();
                }

                $nextDocumentId = $this->getNextDocumentUid($parentId);
                if ($nextDocumentId) {
                    return $this->getFirstChild($nextDocumentId);
                }
            }
        }

        return null;
    }

    /**
     * Find the uid of the first leaf node
     *
     * @access public
     *
     * @param int $uid
     *
     * @return int
     */
    public function getFirstChild(int $uid): int
    {
        $query = $this->createChildQuery($uid);
        $query->setOrderings(['volumeSorting' => QueryInterface::ORDER_ASCENDING]);

        $this->debugQuery($query);

        /** @var Document|null $child */
        $child = $query->execute()->getFirst();

        if ($child === null) {
            return $uid;
        }

        return $this->getFirstChild($child->getUid());
    }

    /**
     * Find the uid of the last leaf node
     *
     * @access public
     *
     * @param int $uid
     *
     * @return int
     */
    public function getLastChild(int $uid): int
    {
        $query = $this->createChildQuery($uid);
        $query->setOrderings(['volumeSorting' => QueryInterface::ORDER_DESCENDING]);

        $this->debugQuery($query);

        /** @var Document|null $child */
        $child = $query->execute()->getFirst();
        if ($child === null) {
            return $uid;
        }

        return $this->getFirstChild($child->getUid());
    }

    /**
     * Create child query.
     *
     * @access private
     *
     * @param int $uid
     *
     * @return QueryInterface<Document>
     */
    private function createChildQuery(int $uid): QueryInterface
    {
        $query = $this->createQuery();
        $query->matching($query->equals('partof', $uid));
        $query->setLimit(1);
        return $query;
    }
}
