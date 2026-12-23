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

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class for accessing and processing the configuration of USE groups.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class UseGroupsConfiguration extends AbstractExtensionConfiguration
{
    /**
     * @access private
     * @var ?UseGroupsConfiguration The instance of singleton.
     */
    private static ?UseGroupsConfiguration $instance = null;

    /**
     * @access private
     * @var string[] The all configurations as strings.
     */
    private array $configurationAsStrings;

    /**
     * Constructor for singleton.
     *
     * @access private
     *
     * @return void
     */
    private function __construct()
    {
        parent::__construct('files');

        $configKeys = [
            'useGroupsImage',
            'useGroupsDisplayImage',
            'useGroupsDownloadImage',
            'useGroupsThumbnail',
            'useGroupsDownload',
            'useGroupsDownloadFile',
            'useGroupsFulltext',
            'useGroupsAudio',
            'useGroupsScore',
            'useGroupsVideo',
            'useGroupsWaveform',
            'useGroupsModel'
        ];

        $this->configurationAsStrings = $this->configuration;

        $useGroups = [];
        foreach ($configKeys as $key) {
            if (!empty($this->configuration[$key])) {
                $useGroups[$key] = GeneralUtility::trimExplode(',', $this->configuration[$key]);
            }
        }
        $this->configuration = $useGroups;
    }

    /**
     * Get the instance of singleton.
     *
     * @access public
     *
     * @return UseGroupsConfiguration
     */
    public static function getInstance(): UseGroupsConfiguration
    {
        if (self::$instance == null) {
            self::$instance = new UseGroupsConfiguration();
        }

        return self::$instance;
    }

    /**
     * Get the configuration for the given use groups type as a comma-separated string.
     *
     * @param string $useType possible values: 'Audio', 'DisplayImage', 'Download', 'DownloadFile', 'DownloadImage', 'Fulltext', 'Image', 'Model', 'Score', 'Thumbnail', 'Video', 'Waveform'
     *
     * @return string
     */
    public function getAsString(string $useType): string
    {
        $useType = 'useGroups' . ucfirst($useType);
        return array_key_exists($useType, $this->configurationAsStrings) ? $this->configurationAsStrings[$useType] : '';
    }

    /**
     * Get the configuration for 'Audio' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getAudio(): array
    {
        return $this->getByType('Audio');
    }

    /**
     * Get the configuration for 'DisplayImage' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getDisplayImage(): array
    {
        $config = $this->getByType('DisplayImage');

        // needs to be kept until version 9.0.0
        if (empty($config)) {
            return $this->getImage();
        }

        return $config;
    }

    /**
     * Get the configuration for 'DownloadImage' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getDownloadImage(): array
    {
        $config = $this->getByType('DownloadImage');

        // needs to be kept until version 9.0.0
        if (empty($config)) {
            return $this->getImage();
        }

        return $config;
    }

    /**
     * Get the configuration for 'Download' use groups type.
     *
     * @access public
     *
     * @deprecated 8.0.0 Setting is splitted so use 'getDownloadFile()'
     *
     * @return string[]
     */
    public function getDownload(): array
    {
        return $this->getByType('Download');
    }

    /**
     * Get the configuration for 'DownloadFile' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getDownloadFile(): array
    {
        $config = $this->getByType('DownloadFile');

        // needs to be kept until version 9.0.0
        if (empty($config)) {
            return $this->getDownload();
        }

        return $config;
    }

    /**
     * Get the configuration for 'Fulltext' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getFulltext(): array
    {
        return $this->getByType('Fulltext');
    }

    /**
     * Get the configuration for 'Image' use groups type.
     *
     * @access public
     *
     * @deprecated 8.0.0 Setting is splitted so use 'getDisplayImage()' or 'getDownloadImage()'
     *
     * @return string[]
     */
    public function getImage(): array
    {
        return $this->getByType('Image');
    }

    /**
     * Get the configuration for 'Model' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getModel(): array
    {
        return $this->getByType('Model');
    }

    /**
     * Get the configuration for 'Score' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getScore(): array
    {
        return $this->getByType('Score');
    }

    /**
     * Get the configuration for 'Thumbnail' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getThumbnail(): array
    {
        return $this->getByType('Thumbnail');
    }

    /**
     * Get the configuration for 'Video' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getVideo(): array
    {
        return $this->getByType('Video');
    }

    /**
     * Get the configuration for 'Waveform' use groups type.
     *
     * @access public
     *
     * @return string[]
     */
    public function getWaveform(): array
    {
        return $this->getByType('Waveform');
    }

    /**
     * Get the configuration for given use groups type.
     *
     * @access private
     *
     * @param string $useType possible values: 'Audio', 'Download', 'Fulltext', 'Image', 'Score', 'Thumbnail', 'Video', 'Waveform', 'Model'
     *
     * @return string[]
     */
    //TODO: replace $useType with enum after dropping PHP 7.x support
    private function getByType(string $useType): array
    {
        $useType = 'useGroups' . ucfirst($useType);
        return array_key_exists($useType, $this->configuration) ? $this->configuration[$useType] : [];
    }
}
