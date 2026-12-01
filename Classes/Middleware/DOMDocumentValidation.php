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

namespace Kitodo\Dlf\Middleware;

use DOMDocument;
use Exception;
use InvalidArgumentException;
use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Configuration\YamlConfigurationProvider;
use Kitodo\Dlf\Service\UrlValidationService;
use Kitodo\Dlf\Validation\DOMDocumentValidationStack;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Extbase\Error\Message;
use TYPO3\CMS\Extbase\Error\Result;

/**
 * Middleware for validation of DOMDocuments.
 *
 * @package TYPO3
 * @subpackage dlf
 * @access public
 */
class DOMDocumentValidation implements MiddlewareInterface
{
    use LoggerAwareTrait;

    private const BAD_REQUEST = 400;
    private const NOT_FOUND = 404;

    private ServerRequestInterface $request;

    /**
     * The service that decides whether a URL may be fetched server-side.
     *
     * @access protected
     * @var UrlValidationService
     */
    protected UrlValidationService $urlValidationService;

    /**
     * Constructs an instance of this middleware.
     *
     * @access public
     *
     * @param UrlValidationService|null $urlValidationService The service that
     *        decides whether a URL may be fetched server-side
     *
     * @return void
     */
    public function __construct(?UrlValidationService $urlValidationService = null)
    {
        $this->urlValidationService = $urlValidationService ?? GeneralUtility::makeInstance(UrlValidationService::class);
    }

    /**
     * The main method of the middleware.
     *
     * @access public
     *
     * @param ServerRequestInterface $request for processing
     * @param RequestHandlerInterface $handler for processing
     *
     * @throws InvalidArgumentException
     *
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->request = $request;
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(static::class);

        $parameters = $request->getQueryParams();

        // Return if not this middleware
        if (!isset($parameters['middleware']) || ($parameters['middleware'] != 'dlf/dom-document-validation')) {
            return $handler->handle($request);
        }

        // check required parameters
        $urlParam = $parameters['url'];
        if (!isset($urlParam)) {
            return $this->getJsonResponse('URL parameter is missing.', self::BAD_REQUEST);
        }

        $typeParam = $parameters['validationType'] ?? null;
        if ($typeParam === null) {
            return $this->getJsonResponse('Validation type parameter is missing.', self::BAD_REQUEST);
        }

        // retrieve the validation configuration before fetching the URL, so
        // that requests for unknown validation types are rejected without
        // issuing a server-side request
        $validationConfiguration = GeneralUtility::makeInstance(YamlConfigurationProvider::class)->getValidationConfiguration((string) $typeParam);

        if (empty($validationConfiguration)) {
            $this->logger->debug('Validation configuration type in validationType parameter "' . $typeParam . '" does not exist.');
            return $this->getJsonResponse('Validation type parameter does not exist.', self::NOT_FOUND);
        }

        // only http/https URLs may be fetched server-side, anything else
        // could be used for server-side request forgery (SSRF)
        if (!Helper::isValidHttpUrl((string) $urlParam)) {
            return $this->getJsonResponse('Parameter "' . $urlParam . '" is not a valid URL.', self::NOT_FOUND);
        }

        // reject hosts that are not allowed to be fetched to prevent SSRF
        if (!$this->isHostAllowed((string) $urlParam, $validationConfiguration)) {
            $this->logger->warning('Attempt to validate document from non-allowed host: ' . $urlParam);
            return $this->getJsonResponse('Host of the given URL is not allowed.', self::BAD_REQUEST);
        }

        // load dom document from url. Helper::getUrl() validates the host
        // again, because it has to send the request to the addresses that it
        // validated, and it validates every redirect target as well. A host
        // allow-list of the validation type is exclusive, which also holds
        // for redirect targets.
        $allowedHosts = $this->getAllowedHosts($validationConfiguration);
        $content = Helper::getUrl((string) $urlParam, false, $allowedHosts, $allowedHosts !== []);
        if ($content === false) {
            return $this->getJsonResponse('Unable to load content from the URL.', self::NOT_FOUND);
        }

        $document = new DOMDocument();
        try {
            if ($document->loadXML($content) === false) {
                return $this->getJsonResponse('Failed to load XML.', self::NOT_FOUND);
            }
        } catch (Exception $e) {
            $this->logger->debug($e->getMessage());
            return $this->getJsonResponse("Content from the URL is not valid XML.", self::BAD_REQUEST);
        }

        // the hostAllowList is middleware configuration, not a validator
        unset($validationConfiguration['hostAllowList']);
        $validationConfiguration = $this->removeDisabledValidators($parameters, $validationConfiguration);

        $validation = GeneralUtility::makeInstance(DOMDocumentValidationStack::class, $validationConfiguration);

        try {
            $result = $validation->validate($document);
        } catch (Exception $e) {
            return $this->getJsonResponse($e->getMessage(), self::BAD_REQUEST);
        }

        // validate and return json response
        $validationResults = $this->getValidationResults($validationConfiguration, $result);

        return $this->getJsonResponse($validationResults);
    }

    /**
     * Get the validation results.
     *
     * @access protected
     *
     * @param mixed[] $configurations The validation configurations.
     * @param Result|null $result The validation result.
     *
     * @return mixed[] The validation results.
     */
    protected function getValidationResults(array $configurations, ?Result $result): array
    {
        $validationResults = [];
        $index = 0;
        if ($result != null) {
            foreach ($configurations as $configuration) {
                $validationResult = [];
                $validationResult['validator']['title'] = $this->getTranslation($configuration['title']);
                if (is_array($configuration['description'])) {
                    $validationResult['validator']['description'] = $this->getTranslation($configuration['description']['key'], $configuration['description']['arguments']);
                } else {
                    $validationResult['validator']['description'] = $this->getTranslation($configuration['description']);
                }
                $stackResult = $result->forProperty((string) $index);
                if ($stackResult->hasErrors()) {
                    $validationResult['results']['errors'] = array_map($this->getMessageText(), $stackResult->getErrors());
                }
                if ($stackResult->hasWarnings()) {
                    $validationResult['results']['warnings'] = array_map($this->getMessageText(), $stackResult->getWarnings());
                }
                if ($stackResult->hasNotices()) {
                    $validationResult['results']['notices'] = array_map($this->getMessageText(), $stackResult->getNotices());
                }
                $validationResults[] = $validationResult;
                $index++;
            }
        }
        return $validationResults;
    }

    /**
     * Get the message.
     *
     * @return \Closure
     */
    protected function getMessageText(): \Closure
    {
        return function (Message $message): string {
            return $message->getMessage();
        };
    }

    /**
     * Removes validators marked as disabled from the configuration.
     *
     * If a validator in the configuration has the disabled flag set to true and its key does not exist in the enabledValidators parameter, it will be removed.
     *
     * @access protected
     *
     * @param mixed[] $parameters The parameters of the middleware.
     * @param mixed[] $validationConfiguration The validation configuration to remove from
     *
     * @return mixed[] The validator configuration without the disabled validators
     */
    protected function removeDisabledValidators(array $parameters, array $validationConfiguration): array
    {
        $enableValidators = [];
        if (array_key_exists("enableValidators", $parameters)) {
            $enableValidators = explode(",", $parameters['enableValidators']);
        }
        foreach ($validationConfiguration as $key => $value) {
            if (isset($value['disabled']) && $value['disabled'] === "true" && !in_array($key, $enableValidators)) {
                unset($validationConfiguration[$key]);
            }
        }
        return $validationConfiguration;
    }

    /**
     * Get the host patterns that may be fetched for the given validation
     * configuration.
     *
     * @access protected
     *
     * @param mixed[] $validationConfiguration The validation configuration of the requested type
     *
     * @return string[] List of host patterns
     */
    protected function getAllowedHosts(array $validationConfiguration): array
    {
        // the YAML configuration may give the list as a string or as a list
        return $this->urlValidationService->parseHostList($validationConfiguration['hostAllowList'] ?? '');
    }

    /**
     * Check whether the host of the given URL may be fetched server-side.
     *
     * Unlike the extension-wide setting general.urlAllowList, a hostAllowList
     * configured for a validation type is exclusive: if it is set, only the
     * listed hosts may be fetched. Without it, hosts that resolve to a public
     * address may be fetched.
     *
     * @access protected
     *
     * @param string $url The URL that is about to be fetched
     * @param mixed[] $validationConfiguration The validation configuration of the requested type
     *
     * @return bool Whether the host of the given URL may be fetched
     */
    protected function isHostAllowed(string $url, array $validationConfiguration): bool
    {
        $allowedHosts = $this->getAllowedHosts($validationConfiguration);
        if ($allowedHosts !== []) {
            $host = $this->urlValidationService->getHost($url);
            return $host !== null && $this->urlValidationService->isHostInAllowList($host, $allowedHosts);
        }
        return $this->urlValidationService->isHostAllowed($url);
    }

    /**
     * Get the translation for a given key.
     *
     * @access protected
     *
     * @param string $key The localization key.
     * @param mixed[]|null $arguments The arguments for the translation.
     *
     * @return string The translated string.
     */
    protected function getTranslation(string $key, ?array $arguments = null): string
    {
        /** @var SiteLanguage $siteLanguage */
        $siteLanguage = $this->request->getAttribute('language') ?? $this->request->getAttribute('site')->getDefaultLanguage();

        /** @var LanguageServiceFactory $languageServiceFactory */
        $languageServiceFactory = GeneralUtility::makeInstance(
            LanguageServiceFactory::class,
        );

        $languageService = $languageServiceFactory
            ->createFromSiteLanguage($siteLanguage);

        if (isset($arguments) && count($arguments) > 0) {
            return vsprintf(
                $languageService->sL($key),
                array_map(fn ($value) => str_starts_with($value, 'EXT:') ? PathUtility::getPublicResourceWebPath($value) : $value, $arguments)
            );
        }
        return $languageService->sL($key);
    }

    /**
     * Get the JSON response.
     *
     * @access protected
     *
     * @param mixed $payload The data to add in the body.
     * @param int $statusCode The status code of the response.
     *
     * @return ResponseInterface The JSON response object.
     */
    public function getJsonResponse(mixed $payload, int $statusCode = 200): ResponseInterface
    {
        /** @var ResponseFactory $responseFactory */
        $responseFactory = GeneralUtility::makeInstance(ResponseFactory::class);
        $response = $responseFactory->createResponse($statusCode)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($payload) ?: '');
        return $response;
    }
}
