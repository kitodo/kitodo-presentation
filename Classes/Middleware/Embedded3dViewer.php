<?php

namespace Kitodo\Dlf\Middleware;

/**
 * (c) Kitodo. Key to digital objects e.V. <contact@kitodo.org>
 *
 * This file is part of the Kitodo and TYPO3 projects.
 *
 * @license GNU General Public License version 3 or later.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Error\Http\InternalServerErrorException;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;
use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderReadPermissionsException;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;

/**
 * Middleware for embedding custom 3D Viewer implementation of the 'dlf' extension.
 *
 * @package TYPO3
 * @subpackage dlf
 * @access public
 */
class Embedded3dViewer implements LoggerAwareInterface, MiddlewareInterface
{
    use LoggerAwareTrait;

    public const VIEWER_FOLDER = "dlf_3d_viewers";
    public const VIEWER_CONFIG_YML = "dlf-3d-viewer.yml";
    private const EXT_KEY = "dlf";

    /**
     * The main method of the middleware.
     *
     * @access public
     *
     * @param ServerRequestInterface $request for processing
     * @param RequestHandlerInterface $handler for processing
     *
     * @return ResponseInterface
     *
     * @throws InternalServerErrorException
     * @throws PageNotFoundException
     * @throws ResourceDoesNotExistException
     * @throws InsufficientFolderReadPermissionsException|InsufficientFolderAccessPermissionsException
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // parameters are sent by POST --> use getParsedBody() instead of getQueryParams()
        $parameters = $request->getQueryParams();
        // Return if not this middleware
        if (!isset($parameters['middleware']) || ($parameters['middleware'] != 'dlf/embedded3dviewer')) {
            return $handler->handle($request);
        }

        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(__CLASS__);

        if (empty($parameters['model'])) {
            return $this->warningResponse('Model url is missing.', $request);
        }

        if (!is_string($parameters['model']) || !$this->isValidModelUrl($parameters['model'])) {
            return $this->warningResponse('Model url is invalid.', $request);
        }

        if (
            isset($parameters['viewerParam'])
            && (!is_array($parameters['viewerParam']) || array_filter($parameters['viewerParam'], fn ($value) => !is_scalar($value)) !== [])
        ) {
            return $this->warningResponse('Viewer parameters are invalid.', $request);
        }

        $modelInfo = PathUtility::pathinfo($parameters['model']);
        $modelFormat = $this->getModelFormat($parameters, (array) $modelInfo);
        if (empty($modelFormat)) {
            return $this->warningResponse('Model format is not provided.', $request);
        }

        if (empty($parameters['viewer'])) {
            // determine viewer from extension configuration
            $viewer = $this->getViewerByExtensionConfiguration($modelFormat);
        } else {
            $viewer = $parameters['viewer'];
        }

        if (!empty($viewer) && (!is_string($viewer) || !preg_match('/^[A-Za-z0-9_-]+$/', $viewer))) {
            return $this->warningResponse('Viewer name is invalid.', $request);
        }

        if (empty($viewer)) {
            if (!in_array(strtolower($modelFormat), ['glb','gltf'])) {
                return $this->warningResponse('The built-in model-viewer does not support the model format "' . $modelFormat . '"', $request);
            }
            return $this->renderDefaultViewer($parameters['model']);
        }

        /** @var StorageRepository $storageRepository */
        $storageRepository = GeneralUtility::makeInstance(StorageRepository::class);
        $defaultStorage = $storageRepository->getDefaultStorage();

        if (!$defaultStorage->hasFolder(self::VIEWER_FOLDER)) {
            return $this->errorResponse('Required folder "' . self::VIEWER_FOLDER . '" was not found in the default storage "' . $defaultStorage->getName() . '"', $request);
        }

        $viewerModules = $defaultStorage->getFolder(self::VIEWER_FOLDER);
        if (!$viewerModules->hasFolder($viewer)) {
            return $this->errorResponse('Viewer folder "' . $viewer . '" was not found under the folder "' . self::VIEWER_FOLDER . '"', $request);
        }

        $viewerFolder = $viewerModules->getSubfolder($viewer);
        if (!$viewerFolder->hasFile(self::VIEWER_CONFIG_YML)) {
            return $this->errorResponse('Viewer folder "' . $viewer . '" does not contain a file named "' . self::VIEWER_CONFIG_YML . '"', $request);
        }

        /** @var YamlFileLoader $yamlFileLoader */
        $yamlFileLoader = GeneralUtility::makeInstance(YamlFileLoader::class);
        $viewerBaseUrl = $this->getViewerBaseUrl($viewerFolder);
        if ($viewerBaseUrl === null) {
            return $this->errorResponse('Could not generate a public URL for viewer folder "' . $viewer . '"', $request);
        }
        $configFile = $viewerFolder->getFile(self::VIEWER_CONFIG_YML);
        $config = $yamlFileLoader->load($configFile->getForLocalProcessing(false))["viewer"];

        if (empty($config["supportedModelFormats"])) {
            return $this->errorResponse('Required key "supportedModelFormats" does not exist in the file "' . self::VIEWER_CONFIG_YML . '" of viewer "' . $viewer . '" or has no value', $request);
        }

        if (array_search(strtolower($modelFormat), array_map('strtolower', $config["supportedModelFormats"])) === false) {
            return $this->warningResponse('Viewer "' . $viewer . '" does not support the model format "' . $modelFormat . '"', $request);
        }

        if (!empty($config["requiredParameters"]) && is_array($config["requiredParameters"])) {
            if (empty($parameters["viewerParam"])) {
                return $this->warningResponse('The required viewer parameters do not exist', $request);
            }

            foreach ($config["requiredParameters"] as $key) {
                if (!array_key_exists($key, $parameters["viewerParam"])) {
                    return $this->warningResponse('Required viewer parameter "' . $key . '" does not exist', $request);
                }
            }
        }

        $html = $this->getViewerHtml($config, $viewerBaseUrl, $viewerFolder, $parameters, (array) $modelInfo);
        return new HtmlResponse($html);
    }

    /**
     * Build the error response.
     *
     * Logs the given message as error and return internal error response.
     *
     * @access public
     *
     * @param string $message
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     *
     * @throws InternalServerErrorException
     */
    public function errorResponse(string $message, ServerRequestInterface $request): ResponseInterface
    {
        /** @var ErrorController $errorController */
        $errorController = GeneralUtility::makeInstance(ErrorController::class);
        $this->logger->error($message);
        return $errorController->internalErrorAction($request, $message);
    }

    /**
     * Build the warning response.
     *
     * Logs the given message as warning and return page not found response.
     *
     * @access public
     *
     * @param string $message
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     *
     * @throws PageNotFoundException
     */
    public function warningResponse(string $message, ServerRequestInterface $request): ResponseInterface
    {
        /** @var ErrorController $errorController */
        $errorController = GeneralUtility::makeInstance(ErrorController::class);
        $this->logger->warning($message);
        return $errorController->pageNotFoundAction($request, $message);
    }

    /**
     * Determines the viewer based on the extension configuration and the given model format.
     *
     * @access private
     *
     * @param $modelFormat string The model format
     *
     * @return string The 3D viewer
     */
    private function getViewerByExtensionConfiguration(string $modelFormat): string
    {
        try {
            $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::EXT_KEY, '3dviewer');
            $viewerModelFormatMappings = explode(";", $extConf['viewerModelFormatMapping']);
            foreach ($viewerModelFormatMappings as $viewerModelFormatMapping) {
                $explodedViewerModelMapping = explode(":", $viewerModelFormatMapping);
                if (count($explodedViewerModelMapping) == 2) {
                    $viewer = trim($explodedViewerModelMapping[0]);
                    $viewerModelFormats = array_map('trim', explode(",", $explodedViewerModelMapping[1]));
                    if (in_array($modelFormat, $viewerModelFormats)) {
                        return $viewer;
                    }
                }
            }
        } catch (Exception $exception) {
            $this->logger->debug($exception->getMessage());
        }
        return $extConf['defaultViewer'] ?? "";
    }

    /**
     * @access protected
     *
     * @param string $viewerUrl
     * @param string $html
     * @param mixed[] $parameters
     * @param string[] $modelInfo
     *
     * @return string
     */
    public function replacePlaceholders(string $viewerUrl, string $html, array $parameters, array $modelInfo): string
    {
        $html = str_replace("{{viewerPath}}", $this->escape($viewerUrl), $html);
        $html = str_replace("{{modelUrl}}", $this->escape($parameters['model']), $html);
        $html = str_replace("{{modelPath}}", $this->escape($modelInfo["dirname"] ?? ''), $html);
        if (!empty($parameters["viewerParam"]) && is_array($parameters["viewerParam"])) {
            foreach ($parameters["viewerParam"] as $key => $value) {
                if (is_scalar($value)) {
                    $html = str_replace("{{viewerParam." . $key . "}}", $this->escape((string) $value), $html);
                }
            }
        }
        return str_replace("{{modelResource}}", $this->escape($modelInfo["basename"] ?? ''), $html);
    }

    /**
     * @access protected
     *
     * @param string $model
     *
     * @return HtmlResponse
     *
     * @throws ResourceDoesNotExistException
     */
    public function renderDefaultViewer(string $model): HtmlResponse
    {
        /** @var ResourceFactory $resourceFactory */
        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        $html = $resourceFactory->retrieveFileOrFolderObject('EXT:dlf/Resources/Public/Html/Embedded3dViewerStandalone.html')->getContents(); // @phpstan-ignore-line
        $file = $resourceFactory->retrieveFileOrFolderObject('EXT:dlf/Resources/Public/JavaScript/Embedded3dViewer/model-viewer-4.1.0.min.js');
        $html = str_replace('{{modelViewerJS}}', PathUtility::getAbsoluteWebPath($this->escape((string) $file->getPublicUrl())), $html);
        $html = str_replace("{{modelUrl}}", $this->escape($model), $html);
        return new HtmlResponse($html);
    }

    /**
     * @access protected
     *
     * @param mixed[] $config
     * @param string $viewerBaseUrl
     * @param Folder $viewerFolder
     * @param mixed[] $parameters
     * @param array<string> $modelInfo
     *
     * @return string
     */
    public function getViewerHtml(array $config, string $viewerBaseUrl, Folder $viewerFolder, array $parameters, array $modelInfo): string
    {
        $htmlFile = "index.html";
        if (!empty($config["base"])) {
            $htmlFile = $config["base"];
        }

        $viewerUrl = $viewerBaseUrl;
        if (!empty($config["url"])) {
            $viewerUrl = rtrim($config["url"]);
        }

        $html = $viewerFolder->getFile($htmlFile)->getContents();
        return $this->replacePlaceholders($viewerUrl, $html, $parameters, $modelInfo);
    }

    /**
     * Get viewer base URL for given folder.
     *
     * @param Folder $viewerFolder
     *
     * @return string|null
     */
    private function getViewerBaseUrl(Folder $viewerFolder): ?string
    {
        $publicUrl = $viewerFolder->getPublicUrl();
        return $publicUrl === null ? null : rtrim($publicUrl, '/') . '/';
    }

    /**
     * Get the model format from parameter or extension.
     *
     * @access protected
     *
     * @param mixed[] $parameters The model format parameter
     * @param array<string> $modelInfo The model info
     *
     * @return string Returns the model format or empty string
     */
    protected function getModelFormat(array $parameters, array $modelInfo): string
    {
        $modelFormat = '';
        if (!empty($parameters['modelFormat'])) {
            $modelFormat = $parameters['modelFormat'];
        } elseif (!empty($modelInfo['extension'])) {
            $modelFormat = $modelInfo['extension'];
        }
        return $modelFormat;
    }

    /**
     * Check that the model url is either an absolute http(s) url or a relative url without scheme.
     *
     * This prevents dangerous schemes like "javascript:" or "data:" from being
     * passed into url attributes of the viewer templates.
     *
     * @access protected
     *
     * @param string $model The model url
     *
     * @return bool
     */
    protected function isValidModelUrl(string $model): bool
    {
        // Reject control characters and whitespace, which browsers strip from urls.
        if (preg_match('/[\x00-\x20\x7F]/', $model)) {
            return false;
        }
        $parsedUrl = parse_url($model);
        if ($parsedUrl === false) {
            return false;
        }
        if (!isset($parsedUrl['scheme'])) {
            // Relative url: make sure it can't be interpreted as having a scheme.
            return !preg_match('/^[^\/?#]*:/', $model);
        }
        return in_array(strtolower($parsedUrl['scheme']), ['http', 'https'], true) && !empty($parsedUrl['host']);
    }

    /**
     * Escape a value for safe output in HTML text or (quoted) attribute context.
     *
     * @access protected
     *
     * @param string $value The value to escape
     *
     * @return string The escaped value
     */
    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
