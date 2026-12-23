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

namespace Kitodo\Dlf\Configuration;

/**
 * Class for accessing the general extension configuration.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class GeneralConfiguration extends AbstractExtensionConfiguration
{
    /**
     * @access private
     * @var ?GeneralConfiguration The instance of singleton.
     */
    private static ?GeneralConfiguration $instance = null;

    /**
     * Constructor for singleton.
     *
     * @access private
     *
     * @return void
     */
    private function __construct()
    {
        parent::__construct('general');
    }

    /**
     * Get the instance of singleton.
     *
     * @access public
     *
     * @return GeneralConfiguration
     */
    public static function getInstance(): GeneralConfiguration
    {
        if (self::$instance === null) {
            self::$instance = new GeneralConfiguration();
        }

        return self::$instance;
    }

    /**
     * Get whether the internal proxy is enabled.
     *
     * @return bool
     */
    public function enableInternalProxy(): bool
    {
        return (bool) ($this->configuration['enableInternalProxy'] ?? false);
    }

    /**
     * Get the configured timeout.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return (int) ($this->configuration['timeout'] ?? 30);
    }

    /**
     * Get the configured user agent.
     *
     * @return string
     */
    public function getUserAgent(): string
    {
        return (string) ($this->configuration['userAgent'] ?? 'Kitodo.Presentation');
    }

    /**
     * Get the configured URL allow list.
     *
     * @return string
     */
    public function getUrlAllowList(): string
    {
        return (string) ($this->configuration['urlAllowList'] ?? '');
    }

    /**
     * Get whether absolute URLs are forced.
     *
     * @return bool
     */
    public function forceAbsoluteUrl(): bool
    {
        return (bool) ($this->configuration['forceAbsoluteUrl'] ?? false);
    }

    /**
     * Get whether HTTPS is forced for absolute URLs.
     *
     * @return bool
     */
    public function forceAbsoluteUrlHttps(): bool
    {
        return (bool) ($this->configuration['forceAbsoluteUrlHttps'] ?? false);
    }

    /**
     * Get whether caching is enabled.
     *
     * @return bool
     */
    public function enableCaching(): bool
    {
        return (bool) ($this->configuration['caching'] ?? false);
    }

    /**
     * Get the cache lifetime for failed document loads.
     *
     * @return int
     */
    public function getFailCacheLifetime(): int
    {
        return (int) ($this->configuration['failCacheLifetime'] ?? 300);
    }

    /**
     * Get the maximum size for remote files in bytes.
     *
     * @return int
     */
    public function getMaxRemoteFileSize(): int
    {
        $maxRemoteFileSize = $this->configuration['maxRemoteFileSize'] ?? 104857600;
        if ($maxRemoteFileSize === '' || (is_int($maxRemoteFileSize) && $maxRemoteFileSize < 0)) {
            return 104857600;
        }
        return (int) $maxRemoteFileSize;
    }

    /**
     * Get whether new collections are published.
     *
     * @return bool
     */
    public function publishNewCollections(): bool
    {
        return (bool) ($this->configuration['publishNewCollections'] ?? true);
    }

    /**
     * Get whether documents are unhidden when indexed.
     *
     * @return bool
     */
    public function unhideOnIndex(): bool
    {
        return (bool) ($this->configuration['unhideOnIndex'] ?? false);
    }

    /**
     * Get whether external APIs are used for metadata.
     *
     * @return bool
     */
    public function useExternalApisForMetadata(): bool
    {
        return (bool) ($this->configuration['useExternalApisForMetadata'] ?? false);
    }

    /**
     * Get the required metadata fields.
     *
     * @return string[]
     */
    public function getRequiredMetadataFields(): array
    {
        return explode(',', $this->configuration['requiredMetadataFields'] ?? 'document_format,record_id');
    }

    /**
     * Get the required metadata fields.
     *
     * @return string
     */
    public function getRequiredMetadataFieldsAsString(): string
    {
        return (string) ($this->configuration['requiredMetadataFields'] ?? 'document_format,record_id');
    }

}
