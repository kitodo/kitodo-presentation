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

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Base class for accessing extension configuration sections.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
abstract class AbstractExtensionConfiguration
{
    /**
     * @access protected
     * @var array<string, mixed> The configured extension settings.
     */
    protected array $configuration = [];

    /**
     * Load the given extension configuration section.
     *
     * @access protected
     *
     * @param string $section The configuration section to load
     *
     * @return void
     */
    protected function __construct(string $section)
    {
        $this->configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('dlf', $section);
    }

    /**
     * Get the configuration.
     *
     * @access public
     *
     * @return array<string, mixed>
     */
    public function get(): array
    {
        return $this->configuration;
    }
}
