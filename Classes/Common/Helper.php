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

use Exception;
use Kitodo\Dlf\Domain\Model\Structure;
use Kitodo\Dlf\Domain\Repository\StructureRepository;
use Kitodo\Dlf\Service\UrlValidationService;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\ConfigurationManager;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Resource\MimeTypeCollection;
use TYPO3\CMS\Core\Resource\MimeTypeDetector;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;

/**
 * Helper class for the 'dlf' extension
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class Helper
{
    /**
     * @access public
     * @static
     * @var string The extension key
     */
    public static string $extKey = 'dlf';

    /**
     * @access protected
     * @static
     * @var string This holds the cipher algorithm
     *
     * @see openssl_get_cipher_methods() for options
     */
    protected static string $cipherAlgorithm = 'aes-256-ctr';

    /**
     * @access protected
     * @static
     * @var string This holds the hash algorithm
     *
     * @see openssl_get_md_methods() for options
     */
    protected static string $hashAlgorithm = 'sha256';

    /**
     * @access protected
     * @static
     * @var mixed[]  A cache remembering which Solr core uid belongs to which index name
     */
    protected static array $indexNameCache = [];

    /**
     * @access protected
     * @var array<string, string> Assignment of mime type to model format
     */
    protected const MIME_TYPE_MODEL_FORMATS = [
        'application/vnd.autodesk.fbx' => 'fbx',
        'text/plain' => 'obj',
        'model/vnd.collada+xml' => 'dae',
        'application/octet-stream' => 'ply',
        'application/x-3ds' => '3ds',
        'application/x-ifc' => 'ifc',
        'model/stl' => 'stl',
        'model/gltf-binary' => 'glb',
        'model/gltf+json' => 'gltf',
        'application/json' => 'json',
        'chemical/x-xyz' => 'xyz',
        'text/html' => 'html'
    ];

    /**
     * @access protected
     * @static
     * @var array<string, AbstractDocument> A list of loaded documents which can be accessed uniquely through a hash
     */
    protected static array $docs = [];

    /**
     * @access protected
     * @static
     * @var string[]|null Cached result of MimeTypeCollection::getMimeTypes()
     */
    protected static ?array $cachedMimeTypes = null;

    /**
     * Generates a flash message and adds it to a message queue.
     *
     * @access public
     *
     * @static
     *
     * @param string $message The body of the message
     * @param string $title The title of the message
     * @param ContextualFeedbackSeverity $severity The message's severity
     * @param bool $session Should the message be saved in the user's session?
     * @param string $queue The queue's unique identifier
     *
     * @return FlashMessageQueue The queue the message was added to
     */
    public static function addMessage(string $message, string $title, ContextualFeedbackSeverity $severity, bool $session = false, string $queue = 'kitodo.default.flashMessages'): FlashMessageQueue
    {
        $flashMessageService = GeneralUtility::makeInstance(FlashMessageService::class);
        $flashMessageQueue = $flashMessageService->getMessageQueueByIdentifier($queue);
        $flashMessage = GeneralUtility::makeInstance(
            FlashMessage::class,
            $message,
            $title,
            $severity,
            $session
        );
        $flashMessageQueue->enqueue($flashMessage);
        return $flashMessageQueue;
    }

    /**
     * Decrypt encrypted value with given control hash
     *
     * @access public
     *
     * @static
     *
     * @param string $encrypted The encrypted value to decrypt
     *
     * @return false|string The decrypted value or false on error
     */
    public static function decrypt(string $encrypted): false|string
    {
        if (
            !in_array(self::$cipherAlgorithm, openssl_get_cipher_methods(true))
            || !in_array(self::$hashAlgorithm, openssl_get_md_methods(true))
        ) {
            self::error('OpenSSL library doesn\'t support cipher and/or hash algorithm');
            return false;
        }
        if (empty(self::getEncryptionKey())) {
            self::error('No encryption key set in TYPO3 configuration');
            return false;
        }

        $length = openssl_cipher_iv_length(self::$cipherAlgorithm);

        if (
            empty($encrypted)
            || strlen($encrypted) < $length
        ) {
            self::error('Invalid parameters given for decryption');
            return false;
        }
        // Split initialization vector and encrypted data.
        $binary = base64_decode($encrypted);
        /** @var int $length */
        $iv = substr($binary, 0, $length);
        $data = substr($binary, $length);
        $key = openssl_digest(self::getEncryptionKey(), self::$hashAlgorithm, true) ?: '';
        // Decrypt data.
        return openssl_decrypt($data, self::$cipherAlgorithm, $key, OPENSSL_RAW_DATA, $iv);
    }

    /**
     * Try to parse $content into a `SimpleXmlElement`. If $content is not a
     * string or does not contain valid XML, `false` is returned.
     *
     * @access public
     *
     * @static
     *
     * @param mixed $content content of file to read
     *
     * @return \SimpleXMLElement|false
     */
    public static function getXmlFileAsString(mixed $content): \SimpleXMLElement|false
    {
        // Don't make simplexml_load_string throw (when $content is an array
        // or object)
        if (!is_string($content)) {
            return false;
        }

        // Turn off libxml's error logging.
        $libxmlErrors = libxml_use_internal_errors(true);

        // Try to load XML from file.
        $xml = simplexml_load_string($content);

        // Reset libxml's error logging.
        libxml_use_internal_errors($libxmlErrors);
        return $xml;
    }

    /**
     * This method checks if a unique document (through hash) is already loaded and returns it. If not loaded yet it will load it into the list
     *
     * @param string $documentLocation The URL of XML file or the IRI of the IIIF resource
     * @param mixed[] $settings
     * @param bool $isTrustedLocation Whether the location originates from a
     *                               trusted source (a database record or the
     *                               configuration) instead of user input
     *
     * @return ?AbstractDocument
     */
    public static function getDocumentInstance(string $documentLocation, array $settings, bool $isTrustedLocation = false): AbstractDocument|null
    {
        $hash = hash('sha256', $documentLocation);
        if (!isset(static::$docs[$hash])) {
            static::$docs[$hash] = AbstractDocument::getInstance($documentLocation, $settings, false, $isTrustedLocation);
        }
        return static::$docs[$hash];
    }

    /**
     * Add a notice message to the TYPO3 log
     *
     * @access public
     *
     * @static
     *
     * @param string $message The message to log
     *
     * @return void
     */
    public static function notice(string $message): void
    {
        $logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(get_called_class());
        $logger->notice($message);
    }

    /**
     * Add a warning message to the TYPO3 log
     *
     * @access public
     *
     * @static
     *
     * @param string $message The message to log
     *
     * @return void
     */
    public static function warning(string $message): void
    {
        $logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(get_called_class());
        $logger->warning($message);
    }

    /**
     * Add an error message to the TYPO3 log
     *
     * @access public
     *
     * @static
     *
     * @param string $message The message to log
     *
     * @return void
     */
    public static function error(string $message): void
    {
        $logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(get_called_class());
        $logger->error($message);
    }

    /**
     * Digest the given string
     *
     * @access public
     *
     * @static
     *
     * @param string $string The string to encrypt
     *
     * @return false|string Hashed string or false on error
     */
    public static function digest(string $string): false|string
    {
        if (!in_array(self::$hashAlgorithm, openssl_get_md_methods(true))) {
            self::error('OpenSSL library doesn\'t support hash algorithm');
            return false;
        }
        // Hash string.
        return openssl_digest($string, self::$hashAlgorithm);
    }

    /**
     * Encrypt the given string
     *
     * @access public
     *
     * @static
     *
     * @param string $string The string to encrypt
     *
     * @return false|string Encrypted string or false on error
     */
    public static function encrypt(string $string): false|string
    {
        if (
            !in_array(self::$cipherAlgorithm, openssl_get_cipher_methods(true))
            || !in_array(self::$hashAlgorithm, openssl_get_md_methods(true))
        ) {
            self::error('OpenSSL library doesn\'t support cipher and/or hash algorithm');
            return false;
        }
        if (empty(self::getEncryptionKey())) {
            self::error('No encryption key set in TYPO3 configuration');
            return false;
        }
        // Generate random initialization vector.
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length(self::$cipherAlgorithm) ?: 0);
        $key = openssl_digest(self::getEncryptionKey(), self::$hashAlgorithm, true) ?: '';
        // Encrypt data.
        $encrypted = openssl_encrypt($string, self::$cipherAlgorithm, $key, OPENSSL_RAW_DATA, $iv);
        // Merge initialization vector and encrypted data.
        if ($encrypted !== false) {
            $encrypted = base64_encode($iv . $encrypted);
        }
        return $encrypted;
    }

    /**
     * Get the registered hook objects for a class
     *
     * @access public
     *
     * @static
     *
     * @param string $scriptRelPath The path to the class file
     *
     * @return object[] Array of hook objects for the class
     */
    public static function getHookObjects(string $scriptRelPath): array
    {
        $hookObjects = [];
        if (is_array(self::getOptions()[self::$extKey . '/' . $scriptRelPath]['hookClass'] ?? null)) {
            foreach (self::getOptions()[self::$extKey . '/' . $scriptRelPath]['hookClass'] as $classRef) {
                // @phpstan-ignore-next-line
                $hookObjects[] = GeneralUtility::makeInstance($classRef);
            }
        }
        return $hookObjects;
    }

    /**
     * Get the "index_name" for a UID
     *
     * @access public
     *
     * @static
     *
     * @param int $uid The UID of the record
     * @param string $table Get the "index_name" from this table
     * @param int $pid Get the "index_name" from this page
     *
     * @return string "index_name" for the given UID
     */
    public static function getIndexNameFromUid(int $uid, string $table, int $pid = -1): string
    {
        // Sanitize input.
        $uid = max($uid, 0);
        if (
            !$uid
            // NOTE: Only use tables that don't have too many entries!
            || !in_array($table, ['tx_dlf_collections', 'tx_dlf_libraries', 'tx_dlf_metadata', 'tx_dlf_metadatasubentries', 'tx_dlf_structures', 'tx_dlf_solrcores'])
        ) {
            self::error('Invalid UID "' . $uid . '" or table "' . $table . '"');
            return '';
        }

        $makeCacheKey = function ($pid, $uid) {
            return $pid . '.' . $uid;
        };

        if (!isset(self::$indexNameCache[$table])) {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
                ->getQueryBuilderForTable($table);

            $result = $queryBuilder
                ->select(
                    $table . '.index_name AS index_name',
                    $table . '.uid AS uid',
                    $table . '.pid AS pid',
                )
                ->from($table)
                ->executeQuery();

            self::$indexNameCache[$table] = [];

            while ($row = $result->fetchAssociative()) {
                self::$indexNameCache[$table][$makeCacheKey($row['pid'], $row['uid'])]
                    = self::$indexNameCache[$table][$makeCacheKey(-1, $row['uid'])]
                    = $row['index_name'];
            }
        }

        $cacheKey = $makeCacheKey($pid, $uid);
        $result = self::$indexNameCache[$table][$cacheKey] ?? '';

        if ($result === '') {
            self::warning('No "index_name" with UID ' . $uid . ' and PID ' . $pid . ' found in table "' . $table . '"');
        }

        return $result;
    }

    /**
     * Reset the index name cache.
     *
     * @access public
     *
     * @static
     *
     * @return void
     */
    public static function resetIndexNameCache(): void
    {
        self::$indexNameCache = [];
    }

    /**
     * Reset the list of loaded documents, e.g. during testing.
     *
     * @access public
     *
     * @static
     *
     * @return void
     */
    public static function resetDocumentInstances(): void
    {
        self::$docs = [];
    }

    /**
     * Get language name from ISO code
     *
     * @access public
     *
     * @static
     *
     * @param string $code ISO 639-1 or ISO 639-2/B language code
     *
     * @return string Localized full name of language or unchanged input
     */
    public static function getLanguageName(string $code): string
    {
        // Analyze code and set appropriate ISO table.
        $isoCode = strtolower(trim($code));
        if (preg_match('/^[a-z]{3}$/', $isoCode)) {
            $file = 'EXT:dlf/Resources/Private/Language/iso-639-2b.xlf';
        } elseif (preg_match('/^[a-z]{2}$/', $isoCode)) {
            $file = 'EXT:dlf/Resources/Private/Language/iso-639-1.xlf';
        } else {
            // No ISO code, return unchanged.
            return $code;
        }
        $lang = LocalizationUtility::translate('LLL:' . $file . ':' . $code);
        if (!empty($lang)) {
            return $lang;
        } else {
            self::notice('Language code "' . $code . '" not found in ISO-639 table');
            return $code;
        }
    }

    /**
     * Get all document structures as array
     *
     * @access public
     *
     * @static
     *
     * @param int $pid Get the "index_name" from this page only, or -1 to ignore storage page filtering
     *
     * @return array<int<1, max>|string, string> Array mapping record UID to its index_name
     */
    public static function getDocumentStructures(int $pid = -1): array
    {
        // Use StructureRepository::findAll() instead of direct DB access.
        // If $pid !== -1 use the given storage pid, otherwise ignore storage pid.
        $structureRepository = GeneralUtility::makeInstance(StructureRepository::class);
        if ($pid !== -1) {
            $structureRepository->useStoragePid(max($pid, 0));
        } else {
            $structureRepository->ignoreStoragePid();
        }

        $allStructures = [];
        $structures = $structureRepository->findAll();

        /** @var Structure $structure */
        foreach ($structures as $structure) {
            $allStructures[$structure->getUid()] = $structure->getIndexName();
        }

        return $allStructures;
    }

    /**
     * Determine whether $url is a valid URL using HTTP or HTTPS scheme.
     *
     * @access public
     *
     * @static
     *
     * @param string $url
     *
     * @return bool
     */
    public static function isValidHttpUrl(string $url): bool
    {
        if (!GeneralUtility::isValidUrl($url)) {
            return false;
        }

        try {
            $uri = new Uri($url);
            // PSR-7 normalizes the scheme to lower case
            return in_array($uri->getScheme(), ['http', 'https'], true);
        } catch (\InvalidArgumentException $e) {
            self::error($e->getMessage());
            return false;
        }
    }

    /**
     * Process a data and/or command map with TYPO3 core engine as admin.
     *
     * @access public
     *
     * @param mixed[] $data Data map
     * @param mixed[] $cmd Command map
     * @param bool $reverseOrder Should the data map be reversed?
     * @param bool $cmdFirst Should the command map be processed first?
     *
     * @return array<string,int> Array of substituted "NEW..." identifiers and their actual UIDs.
     */
    public static function processDatabaseAsAdmin(array $data = [], array $cmd = [], bool $reverseOrder = false, bool $cmdFirst = false): array
    {
        $context = GeneralUtility::makeInstance(Context::class);

        if (
            ApplicationType::fromRequest($GLOBALS['TYPO3_REQUEST'])->isBackend()
            && $context->getPropertyFromAspect('backend.user', 'isAdmin')
        ) {
            // Instantiate TYPO3 core engine.
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            // We do not use workspaces and have to bypass restrictions in DataHandler.
            $dataHandler->bypassWorkspaceRestrictions = true;
            // Load data and command arrays.
            $dataHandler->start($data, $cmd);
            // Process command map first if default order is reversed.
            if (
                !empty($cmd)
                && $cmdFirst
            ) {
                $dataHandler->process_cmdmap();
            }
            // Process data map.
            if (!empty($data)) {
                $dataHandler->reverseOrder = $reverseOrder;
                $dataHandler->process_datamap();
            }
            // Process command map if processing order is not reversed.
            if (
                !empty($cmd)
                && !$cmdFirst
            ) {
                $dataHandler->process_cmdmap();
            }
            return $dataHandler->substNEWwithIDs;
        } else {
            self::error('Current backend user has no admin privileges');
            return [];
        }
    }

    /**
     * Fetches and renders all available flash messages from the queue.
     *
     * @access public
     *
     * @static
     *
     * @param string $queue The queue's unique identifier
     *
     * @return string All flash messages in the queue rendered as HTML.
     */
    public static function renderFlashMessages(string $queue = 'kitodo.default.flashMessages'): string
    {
        $flashMessageService = GeneralUtility::makeInstance(FlashMessageService::class);
        $flashMessageQueue = $flashMessageService->getMessageQueueByIdentifier($queue);
        $flashMessages = $flashMessageQueue->getAllMessagesAndFlush();
        return GeneralUtility::makeInstance(KitodoFlashMessageRenderer::class)
            ->render($flashMessages);
    }

    /**
     * Converts time code to seconds, where time code has one of those formats:
     * - `hh:mm:ss`
     * - `mm:ss`
     * - `ss`
     *
     * Floating point values may be used.
     *
     * @access public
     *
     * @static
     *
     * @param string $timeCode The time code to convert
     *
     * @return float
     */
    public static function timeCodeToSeconds(string $timeCode): float
    {
        $parts = explode(":", $timeCode);

        $totalSeconds = 0;
        $factor = 1;

        // Iterate through $parts reversely
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $totalSeconds += $factor * (float) $parts[$i];
            $factor *= 60;
        }

        return $totalSeconds;
    }

    /**
     * This translates an internal "index_name"
     *
     * @access public
     *
     * @static
     *
     * @param string $indexName The internal "index_name" to translate
     * @param string $table Get the translation from this table
     * @param string $pid Get the translation from this page
     *
     * @return string Localized label for $indexName
     */
    public static function translate(string $indexName, string $table, string $pid): string
    {
        //Check if this table is allowed for translation.
        if (!in_array($table, ['tx_dlf_collections', 'tx_dlf_libraries', 'tx_dlf_metadata', 'tx_dlf_metadatasubentries', 'tx_dlf_structures'])) {
            return $indexName;
        }
        //Get LanguageId (sys_language_uid in Backend) from context
        $languageAspect = GeneralUtility::makeInstance(Context::class)->getAspect('language');
        $languageId = $languageAspect->getContentId();
        //static Array to save all already queried Translations
        static $translations = [];
        //Query Backend for translations for one table and PID combination - only query if not yet done
        if (empty($translations[$table][$pid])) {
            try {
                $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
                    ->getQueryBuilderForTable($table);

                $rows = $queryBuilder
                    ->select(
                        $table . '.label AS label',
                        $table . '.index_name AS index_name',
                        $table . '.sys_language_uid As sys_language_uid'
                    )
                    ->where(
                        $queryBuilder->expr()->eq($table . '.pid', $pid),
                        $queryBuilder->expr()->eq($table . '.deleted', 0)
                    )
                    ->from($table)
                    ->executeQuery()
                    ->fetchAllAssociative();
                foreach ($rows as $row) {
                    $translations[$table][$pid][$row['index_name']][(int) $row['sys_language_uid']] = ['label' => $row['label']];
                }
            } catch (Exception $e) {
                self::error('Error querying backend pool: ' . $e->getMessage());
            }
        }
        //return translation based on parameters table, PID, indexName and languageId, else return indexName
        return isset($translations[$table][$pid][$indexName][$languageId]) ? $translations[$table][$pid][$indexName][$languageId]['label'] : $indexName;
    }

    /**
     * This returns the additional WHERE expression of a table based on its TCA configuration
     *
     * @access public
     *
     * @static
     *
     * @param string $table Table name as defined in TCA
     * @param bool $showHidden Ignore the hidden flag?
     *
     * @return string Additional WHERE expression
     */
    public static function whereExpression(string $table, bool $showHidden = false): string
    {
        if (!Environment::isCli() && ApplicationType::fromRequest($GLOBALS['TYPO3_REQUEST'])->isFrontend()) {
            // Should we ignore the record's hidden flag?
            $ignoreHide = 0;
            if ($showHidden) {
                $ignoreHide = 1;
            }
            /** @var PageRepository $pageRepository */
            $pageRepository = GeneralUtility::makeInstance(PageRepository::class);

            $expression = $pageRepository->enableFields($table, $ignoreHide);
            if (!empty($expression)) {
                return substr($expression, 5);
            } else {
                return '';
            }
        } elseif (Environment::isCli() || ApplicationType::fromRequest($GLOBALS['TYPO3_REQUEST'])->isBackend()) {
            return GeneralUtility::makeInstance(ConnectionPool::class)
                ->getQueryBuilderForTable($table)
                ->expr()
                ->eq($table . '.' . $GLOBALS['TCA'][$table]['ctrl']['delete'], 0);
        } else {
            self::error('Unexpected application type (neither frontend or backend)');
            return '1=-1';
        }
    }

    /**
     * Prevent instantiation by hiding the constructor
     *
     * @access private
     *
     * @return void
     */
    private function __construct()
    {
        // This is a static class, thus no instances should be created.
    }

    /**
     * Returns the LanguageService
     *
     * @access public
     *
     * @static
     *
     * @return LanguageService
     */
    public static function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    /**
     * The maximum number of redirects that are followed by Helper::getUrl().
     *
     * @var int
     */
    protected const MAX_REDIRECTS = 5;

    /**
     * The default maximum size in bytes that a remote file may have before
     * it is refused by Helper::getUrl(). A value of 0 disables the limit.
     *
     * This prevents oversized remote files (e.g. operating system images)
     * from exhausting the PHP process memory when an untrusted location is
     * fetched.
     *
     * @access protected
     *
     * @static
     *
     * @var int
     */
    protected const DEFAULT_MAX_REMOTE_FILE_SIZE = 100 * 1024 * 1024;

    /**
     * Merge the given host patterns with the extension configuration setting
     * "general.urlAllowList".
     *
     * @access protected
     *
     * @static
     *
     * @param string[] $allowedHosts Additional host patterns
     *
     * @return string[] All host patterns that may be fetched even if they do
     *                  not resolve to a public address
     */
    protected static function getConfiguredAllowedHosts(array $allowedHosts = []): array
    {
        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('dlf', 'general');
        /** @var UrlValidationService $urlValidationService */
        $urlValidationService = GeneralUtility::makeInstance(UrlValidationService::class);
        return array_merge(
            $allowedHosts,
            $urlValidationService->parseHostList($extConf['urlAllowList'] ?? '')
        );
    }

    /**
     * Check whether an untrusted URL may be fetched server-side.
     *
     * This is the check that Helper::getUrl() applies to untrusted locations:
     * the URL must be an http(s) URL whose host is either allow-listed (in
     * $allowedHosts or in the extension configuration setting
     * "general.urlAllowList") or resolves to a public address. Callers can
     * use it to tell a location that is refused for policy reasons from a
     * location that fails to load.
     *
     * @access public
     *
     * @static
     *
     * @param string $url The URL to check
     * @param string[] $allowedHosts Additional host patterns that may be
     *                               fetched even if they do not resolve to a
     *                               public address
     *
     * @return bool Whether the URL may be fetched
     */
    public static function isUrlAllowed(string $url, array $allowedHosts = []): bool
    {
        if (!self::isValidHttpUrl($url)) {
            return false;
        }
        /** @var UrlValidationService $urlValidationService */
        $urlValidationService = GeneralUtility::makeInstance(UrlValidationService::class);
        return $urlValidationService->isHostAllowed($url, self::getConfiguredAllowedHosts($allowedHosts));
    }

    /**
     * Replacement for the TYPO3 GeneralUtility::getUrl().
     *
     * This method respects the User Agent settings from extConf and limits
     * the size of the remote file according to the "maxRemoteFileSize"
     * extension setting (0 disables the limit), so that oversized remote
     * files cannot exhaust the PHP process memory.
     *
     * Only http(s) URLs are fetched, so that no stream wrapper such as
     * "file://" or "php://" can be used to read local files. Unless the
     * location is explicitly trusted, the host of the URL must be allowed to
     * be fetched, which prevents server-side request forgery (SSRF). Redirects
     * are followed manually, so that every redirect target is validated as
     * well and cannot be used to reach a host that would not be allowed.
     *
     * The request for a host that was validated by its addresses is sent to
     * exactly these addresses, so that the host name cannot resolve to an
     * internal address when the HTTP client connects (DNS rebinding). This
     * requires the curl handler of the HTTP client and has no effect if the
     * request is sent through a proxy, which resolves the host name itself.
     *
     * @access public
     *
     * @static
     *
     * @param string $url The URL to fetch
     * @param bool $isTrustedLocation Whether the URL originates from a trusted
     *                               source (a database record or the
     *                               configuration) instead of user input.
     *                               Trusted locations are exempt from the host
     *                               check, but their redirect targets on other
     *                               hosts are still validated.
     * @param string[] $allowedHosts Additional host patterns that may be
     *                               fetched even if they do not resolve to a
     *                               public address
     * @param bool $onlyAllowedHosts Whether $allowedHosts is exclusive: only
     *                               the hosts in $allowedHosts may be fetched,
     *                               neither other public hosts nor the hosts
     *                               in "general.urlAllowList". This also
     *                               applies to redirect targets.
     *
     * @return string|false The response body or false on error
     */
    public static function getUrl(string $url, bool $isTrustedLocation = false, array $allowedHosts = [], bool $onlyAllowedHosts = false): string|false
    {
        // Get extension configuration.
        $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('dlf', 'general');
        $maxSize = self::getMaxRemoteFileSize($extConf);

        /** @var UrlValidationService $urlValidationService */
        $urlValidationService = GeneralUtility::makeInstance(UrlValidationService::class);
        if (!$onlyAllowedHosts) {
            $allowedHosts = self::getConfiguredAllowedHosts($allowedHosts);
        }

        /** @var RequestFactory $requestFactory */
        $requestFactory = GeneralUtility::makeInstance(RequestFactory::class);
        $configuration = [
            'timeout' => 30,
            'headers' => [
                'User-Agent' => $extConf['userAgent'] ?? 'Kitodo.Presentation',
            ],
            // Redirects are followed manually below, so that every redirect
            // target can be validated before it is fetched.
            'allow_redirects' => false,
        ];
        // A declared content length that exceeds the limit is refused before
        // the body is transferred at all. The HTTP client aborts the request
        // when this callback throws.
        $declaredSize = 0;
        if ($maxSize !== 0) {
            $configuration['on_headers'] = static function (ResponseInterface $response) use ($maxSize, &$declaredSize): void {
                $declaredSize = (int) $response->getHeaderLine('Content-Length');
                if ($declaredSize > $maxSize) {
                    throw new \OverflowException(
                        'The declared content length of ' . $declaredSize . ' bytes exceeds the maximum allowed size of '
                        . $maxSize . ' bytes.'
                    );
                }
            };
        }

        $currentUrl = $url;
        // A trusted location is exempt from the host check until it
        // redirects to another host.
        $validateHost = !$isTrustedLocation;
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            // Only http(s) may be fetched. GeneralUtility::getUrl() would fall
            // back to file_get_contents() for any other scheme, and curl
            // would read local files for the "file" scheme. The check is
            // repeated for every redirect target, which is under the control
            // of the remote server.
            if (!Helper::isValidHttpUrl($currentUrl)) {
                self::warning('Refused to fetch URL "' . $currentUrl . '" because it is not a valid http(s) URL.');
                return false;
            }
            $configuration['curl'] = [];
            if ($validateHost) {
                $addresses = $urlValidationService->getAddressesOfAllowedHost($currentUrl, $allowedHosts, $onlyAllowedHosts);
                if ($addresses === null) {
                    self::warning('Refused to fetch URL "' . $currentUrl . '" because its host is not allowed.');
                    return false;
                }
                $configuration['curl'] = self::getCurlOptionsForAddresses($currentUrl, $addresses);
            }
            // The body is written to a size limited sink while it is being
            // transferred. A content length may be missing or lie about the
            // actual size, so the HTTP client aborts the transfer as soon as
            // more bytes than allowed have been received, without buffering
            // the whole body in memory first. Unlike the "stream" option this
            // works with both the curl and the PHP stream handler and keeps
            // the overall request timeout in effect.
            $sink = new SizeLimitedStream(new Stream('php://temp', 'r+'), $maxSize);
            $configuration['sink'] = $sink;
            try {
                $response = $requestFactory->request($currentUrl, 'GET', $configuration);
            } catch (\Exception $e) {
                self::warnAboutFailedRequest($currentUrl, $e, $sink, $maxSize, $declaredSize);
                return false;
            }
            $statusCode = $response->getStatusCode();
            if ($statusCode >= 300 && $statusCode < 400 && $response->hasHeader('Location')) {
                $redirectUrl = $urlValidationService->resolveRedirectUrl($currentUrl, $response->getHeaderLine('Location'));
                if ($redirectUrl === null) {
                    self::warning('Could not resolve the redirect target of URL "' . $currentUrl . '".');
                    return false;
                }
                // The redirect target must either stay on the same host or
                // point to a host that is allowed to be fetched, which is
                // checked before the target is fetched.
                if (!$urlValidationService->isSameHost($currentUrl, $redirectUrl)) {
                    $validateHost = true;
                }
                $currentUrl = $redirectUrl;
                continue;
            }
            $body = $response->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }
            return $body->getContents();
        }
        self::warning('Too many redirects while fetching URL "' . $url . '".');
        return false;
    }

    /**
     * Determine the maximum allowed size of a remote file from the extension
     * configuration.
     *
     * The "maxRemoteFileSize" setting is given in bytes, where a value of 0
     * disables the limit. Any value that cannot be interpreted as a
     * non-negative integer (e.g. an empty or non-numeric string) falls back
     * to the default value instead of silently disabling the limit.
     *
     * @access protected
     *
     * @static
     *
     * @param mixed[] $extConf The "general" part of the extension configuration
     *
     * @return int The maximum size in bytes, or 0 if the limit is disabled
     */
    protected static function getMaxRemoteFileSize(array $extConf): int
    {
        $maxSize = $extConf['maxRemoteFileSize'] ?? null;
        if (!MathUtility::canBeInterpretedAsInteger($maxSize) || (int) $maxSize < 0) {
            return self::DEFAULT_MAX_REMOTE_FILE_SIZE;
        }
        return (int) $maxSize;
    }

    /**
     * Write a warning to the log that says why a request of Helper::getUrl()
     * failed.
     *
     * @access protected
     *
     * @static
     *
     * @param string $url The URL that was requested
     * @param \Exception $exception The exception of the failed request
     * @param SizeLimitedStream $sink The stream that received the response body
     * @param int $maxSize The maximum allowed size in bytes, or 0 if there is no limit
     * @param int $declaredSize The content length that the response declared
     *
     * @return void
     */
    protected static function warnAboutFailedRequest(string $url, \Exception $exception, SizeLimitedStream $sink, int $maxSize, int $declaredSize): void
    {
        if ($maxSize !== 0 && $declaredSize > $maxSize) {
            self::warning(
                'Refused to fetch data from URL "' . $url . '" because its content length of'
                . ' ' . $declaredSize . ' bytes exceeds the maximum allowed size of ' . $maxSize . ' bytes.'
            );
        } elseif ($sink->isLimitExceeded()) {
            self::warning(
                'Refused to fetch data from URL "' . $url . '" because its size of at least'
                . ' ' . $sink->getBytesWritten() . ' bytes exceeds the maximum allowed size of ' . $maxSize . ' bytes.'
            );
        } else {
            self::warning('Could not fetch data from URL "' . $url . '". Error: ' . $exception->getMessage() . '.');
        }
    }

    /**
     * Get the curl options that make curl send the request for the given URL
     * to the given addresses, instead of resolving the host name again.
     *
     * @access protected
     *
     * @static
     *
     * @param string $url The URL that is about to be fetched
     * @param string[] $addresses The validated addresses of the host, which
     *                            is empty if the request needs no restriction
     *
     * @return array<int, string[]> The curl options
     */
    protected static function getCurlOptionsForAddresses(string $url, array $addresses): array
    {
        if ($addresses === []) {
            return [];
        }
        return [CURLOPT_RESOLVE => [self::getResolveEntry($url, $addresses)]];
    }

    /**
     * Get the entry for the curl option CURLOPT_RESOLVE that makes curl
     * connect to the given addresses for the host of the given URL.
     *
     * @access protected
     *
     * @static
     *
     * @param string $url The URL that is about to be fetched
     * @param string[] $addresses The addresses to connect to
     *
     * @return string The entry in the format "HOST:PORT:ADDRESS[,ADDRESS]..."
     */
    protected static function getResolveEntry(string $url, array $addresses): string
    {
        // The host has to be given exactly as curl looks it up, i.e. as it
        // is written in the URL (including a trailing dot), but with an
        // internationalized domain name in its ASCII form.
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $asciiHost = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if (is_string($asciiHost)) {
                $host = $asciiHost;
            }
        }
        $port = parse_url($url, PHP_URL_PORT);
        if (!is_int($port)) {
            $port = strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' ? 443 : 80;
        }
        return $host . ':' . $port . ':' . implode(',', $addresses);
    }

    /**
     * Check if given value is a valid XML ID.
     * @see https://www.w3.org/TR/xmlschema-2/#ID
     *
     * @access public
     *
     * @static
     *
     * @param mixed $id The ID value to check
     *
     * @return bool TRUE if $id is valid XML ID, FALSE otherwise
     */
    public static function isValidXmlId(mixed $id): bool
    {
        return preg_match('/^[_a-z][_a-z0-9-.]*$/i', $id) === 1;
    }

    /**
     * Get options from local configuration.
     *
     * @access private
     *
     * @static
     *
     * @return array<string,mixed>
     */
    private static function getOptions(): array
    {
        return self::getLocalConfigurationByPath('SC_OPTIONS');
    }

    /**
     * Get encryption key from local configuration.
     *
     * @access private
     *
     * @static
     *
     * @return string|null
     */
    private static function getEncryptionKey(): ?string
    {
        return self::getLocalConfigurationByPath('SYS/encryptionKey');
    }

    /**
     * Get local configuration for given path.
     *
     * @access private
     *
     * @static
     *
     * @param string $path
     *
     * @return mixed
     */
    private static function getLocalConfigurationByPath(string $path): mixed
    {
        $configurationManager = GeneralUtility::makeInstance(ConfigurationManager::class);

        if (array_key_exists(strtok($path, '/') ?: '', $configurationManager->getLocalConfiguration())) {
            return $configurationManager->getLocalConfigurationValueByPath($path);
        }

        return ArrayUtility::getValueByPath($GLOBALS['TYPO3_CONF_VARS'], $path);
    }

    /**
     * Filters a file based on its mimetype.
     *
     * This method checks if the provided file array contains a specified mimetype key and
     * verifies if the mimetype belongs to any of the allowed mimetypes or matches any of the additional custom mimetypes.
     *
     * @access public
     *
     * @param mixed $file The file array to filter
     * @param mixed[] $allowedCategories The allowed MIME type categories to filter by (e.g., ['audio'], ['video'] or ['image', 'application'])
     * @param null|bool|mixed[] $dlfMimeTypes Optional array of custom dlf mimetype keys to filter by. Default is null.
     *                      - null: use no custom dlf mimetypes
     *                      - true: use all custom dlf mimetypes
     *                      - array: use only specific types - Accepted values: 'IIIF', 'IIP', 'ZOOMIFY', 'JPG'
     * @param string $mimeTypeKey The key used to access the mimetype in the file array (default is 'mimetype')
     *
     * @return bool True if the file mimetype belongs to any of the allowed mimetypes or matches any custom dlf mimetypes, false otherwise
     */
    public static function filterFilesByMimeType(mixed $file, array $allowedCategories, null|bool|array $dlfMimeTypes = null, string $mimeTypeKey = 'mimetype'): bool
    {
        if (empty($allowedCategories) && empty($dlfMimeTypes)) {
            return false;
        }

        // Retrieves MIME types from the TYPO3 Core MimeTypeCollection and cache them for the request
        if (self::$cachedMimeTypes === null) {
            $mimeTypeCollection = GeneralUtility::makeInstance(MimeTypeCollection::class);
            /** @var string[] $mimeTypes */
            $mimeTypes = $mimeTypeCollection->getMimeTypes();
            self::$cachedMimeTypes = $mimeTypes;
        } else {
            $mimeTypes = self::$cachedMimeTypes;
        }

        $allowedMimeTypes = array_filter(
            $mimeTypes,
            function ($mimeType) use ($allowedCategories) {
                foreach ($allowedCategories as $category) {
                    if (str_starts_with($mimeType, $category . '/')) {
                        return true;
                    }
                }
                return false;
            }
        );

        // Custom dlf MIME types
        $dlfMimeTypeArray = [
            'IIIF' => 'application/vnd.kitodo.iiif',
            'IIP' => 'application/vnd.netfpx',
            'ZOOMIFY' => 'application/vnd.kitodo.zoomify',
            'JPG' => 'image/jpg' // Wrong declared JPG MIME type in falsy METS Files for JPEG files
        ];

        // Apply filtering to the custom dlf MIME type array
        $filteredDlfMimeTypes = match (true) {
            $dlfMimeTypes === null => [],
            $dlfMimeTypes === true => $dlfMimeTypeArray,
            is_array($dlfMimeTypes) => array_intersect_key($dlfMimeTypeArray, array_flip($dlfMimeTypes)),
            default => []
        };

        // Actual filtering to check if the file's MIME type is allowed
        if (is_array($file) && isset($file[$mimeTypeKey])) {
            return in_array($file[$mimeTypeKey], $allowedMimeTypes) ||
                   in_array($file[$mimeTypeKey], $filteredDlfMimeTypes);
        } else {
            self::warning('MIME type validation failed: File array is invalid or MIME type key is not set. File array: ' . json_encode($file) . ', mimeTypeKey: ' . $mimeTypeKey);
            return false;
        }
    }

    /**
     * Get file extensions for a given MIME type
     *
     * @access public
     *
     * @static
     *
     * @param string $mimeType
     *
     * @return string[]
     */
    public static function getFileExtensionsForMimeType(string $mimeType): array
    {
        $mimeTypeDetector = GeneralUtility::makeInstance(MimeTypeDetector::class);
        return $mimeTypeDetector->getFileExtensionsForMimeType($mimeType);
    }

    /**
     * Get MIME types for a given file extension
     *
     * @access public
     *
     * @param string $fileExtension
     *
     * @return string[]
     */
    public static function getMimeTypesForFileExtension(string $fileExtension): array
    {
        $mimeTypeDetector = GeneralUtility::makeInstance(MimeTypeDetector::class);
        return $mimeTypeDetector->getMimeTypesForFileExtension($fileExtension);
    }

    /**
     * Get the assigned model format of mime type.
     *
     * @access public
     *
     * @static
     *
     * @param string $mimeType The mime type of file
     *
     * @return string The model format
     */
    public static function getModelFormatOfMimeType(string $mimeType): string
    {
        $modelFormat = '';
        if (array_key_exists($mimeType, self::MIME_TYPE_MODEL_FORMATS)) {
            return self::MIME_TYPE_MODEL_FORMATS[$mimeType];
        }
        return $modelFormat;
    }
}
