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

if (!defined('TYPO3')) {
    die('Access denied.');
}

$extensionName = 'Dlf';

$excludeList = 'layout,select_key,pages,recursive';
$addList = 'pi_flexform';

$flexFormsPathPrefix = 'FILE:EXT:dlf/Configuration/FlexForms/';
$iconsDirectory = 'EXT:dlf/Resources/Public/Icons/';
$langFile = 'LLL:EXT:dlf/Resources/Private/Language/locallang_be.xlf:';
$title = '.plugin.title';

// Plugin "annotation".
\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Annotation',
    $langFile . 'annotation' . $title,
);

// Plugin "basket".
$plugin = 'dlf_basket';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Basket.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Basket',
    $langFile . 'basket' . $title,
    $iconsDirectory . 'tx-dlf-basket.svg'
);

// Plugin "calendar".
$plugin = 'dlf_calendar';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Calendar.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Calendar',
    $langFile . 'calendar' . $title,
    $iconsDirectory . 'tx-dlf-calendar.svg'
);

// Plugin "collection".
$plugin = 'dlf_collection';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Collection.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Collection',
    $langFile . 'collection' . $title,
    $iconsDirectory . 'tx-dlf-collection.svg'
);

// Plugin "embedded3dviewer".
$plugin = 'dlf_embedded3dviewer';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    'dlf_embedded3dviewer',
    $flexFormsPathPrefix . 'Embedded3dViewer.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Embedded3dViewer',
    $langFile . 'embedded3dViewer' . $title,
    $iconsDirectory . 'tx-dlf-embedded3dviewer.svg'
);

// Plugin "validation".
$plugin = 'dlf_validation';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    'dlf_validation',
    $flexFormsPathPrefix . 'Validation.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Validation',
    $langFile . 'validation' . $title,
    $iconsDirectory . 'tx-dlf-validation.svg'
);

// Plugin "feeds".
$plugin = 'dlf_feeds';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Feeds.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Feeds',
    $langFile . 'feeds' . $title,
    $iconsDirectory . 'tx-dlf-feeds.svg'
);

// Plugin "listview".
$plugin = 'dlf_listview';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'ListView.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'ListView',
    $langFile . 'listView' . $title,
    $iconsDirectory . 'tx-dlf-listview.svg'
);

// Plugin "mediaplayer".
$plugin = 'dlf_mediaplayer';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'MediaPlayer.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'MediaPlayer',
    $langFile . 'mediaPlayer' . $title,
    $iconsDirectory . 'tx-dlf-mediaplayer.svg'
);

// Plugin "metadata".
$plugin = 'dlf_metadata';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Metadata.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Metadata',
    $langFile . 'metadata' . $title,
    $iconsDirectory . 'tx-dlf-metadata.svg'
);

// Plugin "navigation".
$plugin = 'dlf_navigation';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Navigation.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Navigation',
    $langFile . 'navigation' . $title,
    $iconsDirectory . 'tx-dlf-navigation.svg'
);

// Plugin "oaipmh".
$plugin = 'dlf_oaipmh';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'OaiPmh.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'OaiPmh',
    $langFile . 'oaiPmh' . $title,
    $iconsDirectory . 'tx-dlf-oaipmh.svg'
);

// Plugin "pagegrid".
$plugin = 'dlf_pagegrid';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'PageGrid.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'PageGrid',
    $langFile . 'pageGrid' . $title,
    $iconsDirectory . 'tx-dlf-pagegrid.svg'
);

// Plugin "pageview".
$plugin = 'dlf_pageview';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'PageView.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'PageView',
    $langFile . 'pageView' . $title,
    $iconsDirectory . 'tx-dlf-pageview.svg'
);

// Plugin "search".
$plugin = 'dlf_search';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Search.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Search',
    $langFile . 'search' . $title,
    $iconsDirectory . 'tx-dlf-search.svg'
);

// Plugin "statistics".
$plugin = 'dlf_statistics';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Statistics.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Statistics',
    $langFile . 'statistics' . $title,
    $iconsDirectory . 'tx-dlf-statistics.svg'
);

// Plugin "tableofcontents".
$plugin = 'dlf_tableofcontents';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'TableOfContents.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'TableOfContents',
    $langFile . 'tableOfContents' . $title,
    $iconsDirectory . 'tx-dlf-tableofcontents.svg'
);

// Plugin "toolbox".
$plugin = 'dlf_toolbox';

$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_excludelist'][$plugin] = $excludeList;
$GLOBALS['TCA']['tt_content']['types']['list']['subtypes_addlist'][$plugin] = $addList;
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPiFlexFormValue(
    $plugin,
    $flexFormsPathPrefix . 'Toolbox.xml'
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
    $extensionName,
    'Toolbox',
    $langFile . 'toolbox' . $title,
    $iconsDirectory . 'tx-dlf-toolbox.svg'
);
