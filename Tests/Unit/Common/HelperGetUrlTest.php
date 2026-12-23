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

namespace Kitodo\Dlf\Tests\Unit\Common;

use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Configuration\GeneralConfiguration;
use Kitodo\Dlf\Service\UrlValidationService;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use ReflectionProperty;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests the host validation of Helper::getUrl().
 *
 * The host names are resolved by a UrlValidationService with a fixed list of
 * addresses, and the requests are recorded instead of being sent.
 */
class HelperGetUrlTest extends UnitTestCase
{
    /**
     * The addresses that the host names used in the tests resolve to.
     */
    private const ADDRESSES = [
        'public.example.org' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'],
        'other.example.org' => ['93.184.216.35'],
        'internal.example.org' => ['10.0.0.1'],
    ];

    /**
     * @var mixed The extension configuration before the test
     */
    private mixed $extensionConfigurationBackup = null;

    /**
     * @var array<int, array{string, mixed[]}> The URL and the options of the requests that were sent
     */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetGeneralConfiguration();

        $logManager = $this->createMock(LogManager::class);
        $logManager->method('getLogger')->willReturn($this->createMock(Logger::class));
        GeneralUtility::setSingletonInstance(LogManager::class, $logManager);

        $this->extensionConfigurationBackup = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['dlf'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['dlf'] = [
            'general' => ['urlAllowList' => 'internal.example.org'],
        ];
    }

    protected function tearDown(): void
    {
        if ($this->extensionConfigurationBackup === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['dlf']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['dlf'] = $this->extensionConfigurationBackup;
        }
        $this->resetGeneralConfiguration();
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function resetGeneralConfiguration(): void
    {
        (new ReflectionProperty(GeneralConfiguration::class, 'instance'))->setValue(null, null);
    }

    /**
     * Call Helper::getUrl() with the given arguments, with the given
     * responses served for its requests.
     *
     * @param ResponseInterface[] $responses The responses to serve, one per request
     * @param mixed ...$arguments The arguments of Helper::getUrl()
     *
     * @return string|false The result of Helper::getUrl()
     */
    private function getUrl(array $responses, mixed ...$arguments): string|false
    {
        $this->requests = [];
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            function (string $uri, string $method, array $options) use (&$responses): ResponseInterface {
                self::assertSame('GET', $method);
                $this->requests[] = [$uri, $options];
                return array_shift($responses);
            }
        );
        GeneralUtility::addInstance(RequestFactory::class, $requestFactory);

        // Helper::getUrl() creates up to two instances of the service.
        $urlValidationService = new class () extends UrlValidationService {
            protected function resolveAddresses(string $host): array
            {
                return HelperGetUrlTest::getAddresses($host);
            }
        };
        GeneralUtility::addInstance(UrlValidationService::class, $urlValidationService);
        GeneralUtility::addInstance(UrlValidationService::class, $urlValidationService);

        return Helper::getUrl(...$arguments);
    }

    /**
     * Get the addresses that the given host name resolves to in the tests.
     *
     * @param string $host The host name
     *
     * @return string[] The addresses
     */
    public static function getAddresses(string $host): array
    {
        return self::ADDRESSES[$host] ?? [];
    }

    /**
     * Create a response with the given body.
     */
    private static function createResponse(string $body): ResponseInterface
    {
        $response = new Response();
        $response->getBody()->write($body);
        $response->getBody()->rewind();
        return $response;
    }

    /**
     * Create a response that redirects to the given location.
     */
    private static function createRedirect(string $location): ResponseInterface
    {
        return new Response(null, 302, ['Location' => $location]);
    }

    /**
     * Get the addresses that the request with the given index was pinned to.
     *
     * @return string[]|null The entries of the curl option CURLOPT_RESOLVE or null if there is none
     */
    private function getPinnedAddresses(int $index): ?array
    {
        return $this->requests[$index][1]['curl'][CURLOPT_RESOLVE] ?? null;
    }

    #[Test]
    public function untrustedPublicHostIsPinnedToValidatedAddresses(): void
    {
        $result = $this->getUrl([self::createResponse('content')], 'https://public.example.org/mets.xml');

        self::assertSame('content', $result);
        self::assertCount(1, $this->requests);
        self::assertSame(
            ['public.example.org:443:93.184.216.34,2606:2800:220:1:248:1893:25c8:1946'],
            $this->getPinnedAddresses(0)
        );
    }

    #[Test]
    public function portOfUrlIsUsedForPinning(): void
    {
        $this->getUrl([self::createResponse('content')], 'http://other.example.org:8080/mets.xml');
        self::assertSame(['other.example.org:8080:93.184.216.35'], $this->getPinnedAddresses(0));

        $this->getUrl([self::createResponse('content')], 'http://other.example.org/mets.xml');
        self::assertSame(['other.example.org:80:93.184.216.35'], $this->getPinnedAddresses(0));
    }

    #[Test]
    public function untrustedInternalHostIsRefused(): void
    {
        self::assertFalse($this->getUrl([], 'http://10.0.0.2/mets.xml'));
        self::assertFalse($this->getUrl([], 'http://unresolvable.example.org/mets.xml'));
        self::assertSame([], $this->requests);
    }

    #[Test]
    public function allowListedHostAndIpAddressAreNotPinned(): void
    {
        self::assertSame('content', $this->getUrl([self::createResponse('content')], 'http://internal.example.org/mets.xml'));
        self::assertNull($this->getPinnedAddresses(0));

        self::assertSame('content', $this->getUrl([self::createResponse('content')], 'http://93.184.216.34/mets.xml'));
        self::assertNull($this->getPinnedAddresses(0));
    }

    #[Test]
    public function trustedLocationIsNotValidatedUntilItRedirectsToAnotherHost(): void
    {
        $result = $this->getUrl(
            [
                self::createRedirect('/other.xml'),
                self::createRedirect('https://public.example.org/mets.xml'),
                self::createResponse('content'),
            ],
            'http://10.0.0.2/mets.xml',
            true
        );

        self::assertSame('content', $result);
        self::assertSame('http://10.0.0.2/other.xml', $this->requests[1][0]);
        self::assertNull($this->getPinnedAddresses(0));
        self::assertNull($this->getPinnedAddresses(1));
        self::assertSame(
            ['public.example.org:443:93.184.216.34,2606:2800:220:1:248:1893:25c8:1946'],
            $this->getPinnedAddresses(2)
        );
    }

    #[Test]
    public function redirectToInternalHostIsRefused(): void
    {
        $result = $this->getUrl(
            [self::createRedirect('http://10.0.0.2/secret'), self::createResponse('secret')],
            'https://public.example.org/mets.xml'
        );

        self::assertFalse($result);
        self::assertCount(1, $this->requests);
    }

    #[Test]
    public function redirectOnSameHostIsValidatedAgainForUntrustedLocation(): void
    {
        $result = $this->getUrl(
            [self::createRedirect('/other.xml'), self::createResponse('content')],
            'http://other.example.org/mets.xml'
        );

        self::assertSame('content', $result);
        self::assertSame(['other.example.org:80:93.184.216.35'], $this->getPinnedAddresses(0));
        self::assertSame(['other.example.org:80:93.184.216.35'], $this->getPinnedAddresses(1));
    }

    #[Test]
    public function exclusiveAllowListAppliesToRedirectTargets(): void
    {
        // The redirect target is a public host, but it is not in the
        // exclusive allow-list.
        $result = $this->getUrl(
            [self::createRedirect('https://public.example.org/mets.xml'), self::createResponse('content')],
            'http://other.example.org/mets.xml',
            false,
            ['other.example.org'],
            true
        );

        self::assertFalse($result);
        self::assertCount(1, $this->requests);
    }

    #[Test]
    public function exclusiveAllowListIgnoresGeneralAllowList(): void
    {
        // The host is in "general.urlAllowList", but not in the exclusive
        // allow-list.
        $result = $this->getUrl([], 'http://internal.example.org/mets.xml', false, ['other.example.org'], true);

        self::assertFalse($result);
        self::assertSame([], $this->requests);
    }

    #[Test]
    public function exclusiveAllowListAllowsRedirectToListedHost(): void
    {
        $result = $this->getUrl(
            [self::createRedirect('http://internal.example.org/mets.xml'), self::createResponse('content')],
            'http://other.example.org/mets.xml',
            false,
            ['other.example.org', 'internal.example.org'],
            true
        );

        self::assertSame('content', $result);
        self::assertCount(2, $this->requests);
    }
}
