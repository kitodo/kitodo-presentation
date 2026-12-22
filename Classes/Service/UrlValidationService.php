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

namespace Kitodo\Dlf\Service;

/**
 * Decides whether a URL may be fetched by the server.
 *
 * The rules implemented here prevent server-side request forgery (SSRF) and
 * local file inclusion (LFI):
 *
 * - only http(s) URLs are considered, so that no stream wrapper such as
 *   "file://" or "php://" can be used to read local files,
 * - a host may be fetched if it is explicitly listed in an allow-list, or
 * - if all of the addresses it resolves to are globally routable.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 **/
class UrlValidationService
{
    /**
     * Split a comma-separated list of host patterns into a list of hosts.
     *
     * @access public
     *
     * @param mixed $hostList Comma-separated list of host names, optionally
     *                        using a leading "*." for wildcard subdomains
     *
     * @return string[] List of host patterns
     */
    public function parseHostList(mixed $hostList): array
    {
        if (is_array($hostList)) {
            $hostList = implode(',', $hostList);
        }
        if (!is_string($hostList)) {
            return [];
        }
        $hosts = [];
        foreach (explode(',', $hostList) as $host) {
            $host = strtolower(trim($host));
            if ($host !== '') {
                $hosts[] = $host;
            }
        }
        return $hosts;
    }

    /**
     * Get the host of the given URL.
     *
     * @access public
     *
     * @param string $url The URL to inspect
     *
     * @return string|null The lower-cased host or null if the URL has none
     */
    public function getHost(string $url): ?string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '') {
            return null;
        }
        return strtolower($host);
    }

    /**
     * Check whether the given URL may be fetched server-side.
     *
     * A URL may be fetched if its host is listed in $allowedHosts or if all
     * addresses the host resolves to are public. The allow-list therefore
     * only adds hosts; it never restricts public hosts.
     *
     * @access public
     *
     * @param string $url The URL to check
     * @param string[] $allowedHosts Host patterns that may be fetched even if
     *                               they do not resolve to a public address
     *
     * @return bool Whether the URL may be fetched
     */
    public function isHostAllowed(string $url, array $allowedHosts = []): bool
    {
        $host = $this->getHost($url);
        if ($host === null) {
            return false;
        }
        if ($this->isHostInAllowList($host, $allowedHosts)) {
            return true;
        }
        // hosts that are not allow-listed must resolve to public addresses
        return $this->resolvesToPublicAddress($host);
    }

    /**
     * Check whether the given host matches one of the allowed host patterns.
     *
     * A pattern is either an exact host name or a wildcard such as
     * "*.example.org", which matches "example.org" and all of its subdomains.
     *
     * @access public
     *
     * @param string $host The host to check
     * @param string[] $allowedHosts List of host patterns
     *
     * @return bool Whether the host is allowed
     */
    public function isHostInAllowList(string $host, array $allowedHosts): bool
    {
        $host = strtolower($host);
        foreach ($allowedHosts as $allowed) {
            $allowed = strtolower(trim((string) $allowed));
            if ($allowed === '') {
                continue;
            }
            if (str_starts_with($allowed, '*.')) {
                // wildcard entries such as "*.example.org" match the
                // host "example.org" and all of its subdomains
                $base = substr($allowed, 2);
                if ($host === $base || str_ends_with($host, '.' . $base)) {
                    return true;
                }
            } elseif ($host === $allowed) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check whether two URLs point to the same host.
     *
     * @access public
     *
     * @param string $url The first URL
     * @param string $otherUrl The second URL
     *
     * @return bool Whether both URLs use the same host
     */
    public function isSameHost(string $url, string $otherUrl): bool
    {
        $host = $this->getHost($url);
        $otherHost = $this->getHost($otherUrl);
        return $host !== null && $host === $otherHost;
    }

    /**
     * Check whether the given URL may be fetched server-side and get the
     * addresses that the request has to be sent to.
     *
     * A host that is not listed in $allowedHosts is only allowed if all of
     * the addresses it resolves to are public. Checking the addresses is not
     * sufficient on its own, however: the HTTP client resolves the host name
     * again when it connects, and the DNS server of an attacker can give a
     * public address for the check and an internal one for the request (DNS
     * rebinding). The request therefore has to be sent to the addresses that
     * were checked, which are returned by this method.
     *
     * @access public
     *
     * @param string $url The URL to check
     * @param string[] $allowedHosts Host patterns that may be fetched even if
     *                               they do not resolve to a public address
     * @param bool $onlyAllowedHosts Whether only the hosts in $allowedHosts
     *                               may be fetched, so that a host is refused
     *                               even if it resolves to a public address
     *
     * @return string[]|null Null if the URL must not be fetched. Otherwise the
     *                       list of validated addresses of the host that the
     *                       request has to be sent to, which is empty if the
     *                       host is allow-listed or an IP address and
     *                       therefore needs no such restriction.
     */
    public function getAddressesOfAllowedHost(string $url, array $allowedHosts = [], bool $onlyAllowedHosts = false): ?array
    {
        $host = $this->getHost($url);
        if ($host === null) {
            return null;
        }
        if ($this->isHostInAllowList($host, $allowedHosts)) {
            return [];
        }
        if ($onlyAllowedHosts) {
            return null;
        }
        // hosts that are not allow-listed must resolve to public addresses
        $addresses = $this->getPublicAddresses($host);
        if ($addresses === []) {
            return null;
        }
        // an IP address is not resolved, so there is nothing to restrict
        return $this->getIpAddress($host) !== null ? [] : $addresses;
    }

    /**
     * Check whether a hostname resolves to a public (non-reserved) address.
     *
     * @access public
     *
     * @param string $host The hostname to check
     *
     * @return bool Whether all resolved addresses are public
     */
    public function resolvesToPublicAddress(string $host): bool
    {
        return $this->getPublicAddresses($host) !== [];
    }

    /**
     * Get the addresses of a host if all of them are public (non-reserved).
     *
     * @access public
     *
     * @param string $host The hostname or IP address to check
     *
     * @return string[] The addresses of the host, or an empty list if the
     *                  host cannot be resolved or if any of its addresses is
     *                  not public
     */
    public function getPublicAddresses(string $host): array
    {
        // treat the host as an IP address directly (this also covers IPv6
        // literals, with or without surrounding square brackets)
        $ipAddress = $this->getIpAddress($host);
        if ($ipAddress !== null) {
            return $this->isPublicAddress($ipAddress) ? [$ipAddress] : [];
        }

        // Unresolvable hosts are rejected, because their addresses cannot
        // be checked.
        $addresses = $this->resolveAddresses($host);
        foreach ($addresses as $address) {
            if (!$this->isPublicAddress($address)) {
                return [];
            }
        }
        return $addresses;
    }

    /**
     * Get the IP address that is given as a host.
     *
     * @access protected
     *
     * @param string $host The host, which is either a hostname or an IP
     *                     address (an IPv6 address may be enclosed in square
     *                     brackets)
     *
     * @return string|null The IP address without square brackets or null if
     *                     the host is not an IP address
     */
    protected function getIpAddress(string $host): ?string
    {
        $candidate = ltrim($host, '[');
        $candidate = rtrim($candidate, ']');
        return filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : null;
    }

    /**
     * Resolve a host name to all of its addresses.
     *
     * Both IPv4 (A) and IPv6 (AAAA) records are taken into account, because
     * a host with a public A record but a private AAAA record would
     * otherwise be able to bypass an IPv4-only check.
     *
     * @access protected
     *
     * @param string $host The hostname to resolve
     *
     * @return string[] List of IP addresses
     */
    protected function resolveAddresses(string $host): array
    {
        $addresses = [];
        $ipv4Addresses = gethostbynamel($host);
        if (is_array($ipv4Addresses)) {
            $addresses = $ipv4Addresses;
        }
        if (function_exists('dns_get_record')) {
            $ipv6Records = @dns_get_record($host, DNS_AAAA);
            if (is_array($ipv6Records)) {
                foreach ($ipv6Records as $record) {
                    if (!empty($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        }
        return array_values(array_unique($addresses));
    }

    /**
     * Check whether an IP address is a public address, i.e. not loopback,
     * private (RFC 1918), link-local, or otherwise reserved.
     *
     * The decision is left to PHP: FILTER_FLAG_GLOBAL_RANGE only accepts
     * addresses that are globally reachable according to the IANA special
     * purpose address registries (RFC 6890). This also rejects IPv4-mapped
     * IPv6 addresses such as ::ffff:127.0.0.1, which would otherwise allow
     * to bypass the IPv4 checks.
     *
     * The list of special purpose ranges differs slightly between PHP
     * versions, for example 6to4 addresses (2002::/16) are only rejected
     * since PHP 8.3.
     *
     * @access public
     *
     * @param string $address The IP address to check
     *
     * @return bool Whether the address is a public address
     */
    public function isPublicAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /**
     * Resolve the target of a redirect against the URL it was sent from.
     *
     * @access public
     *
     * @param string $baseUrl The URL the redirect was sent from
     * @param string $location The value of the "Location" header
     *
     * @return string|null The absolute redirect target or null if it cannot
     *                     be resolved
     */
    public function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }
        // an absolute URL with a scheme is used as it is
        if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*:#', $location)) {
            return $location;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        // a protocol-relative URL inherits the scheme of the base URL
        if (str_starts_with($location, '//')) {
            return $base['scheme'] . ':' . $location;
        }

        // split off fragment and query
        $fragment = '';
        $position = strpos($location, '#');
        if ($position !== false) {
            $fragment = substr($location, $position);
            $location = substr($location, 0, $position);
        }
        $query = '';
        $position = strpos($location, '?');
        if ($position !== false) {
            $query = substr($location, $position);
            $location = substr($location, 0, $position);
        }

        // build the path
        if ($location === '') {
            $path = $base['path'] ?? '/';
        } elseif (str_starts_with($location, '/')) {
            $path = $location;
        } else {
            $basePath = $base['path'] ?? '/';
            $path = substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $location;
        }
        $path = $this->normalizePath($path);

        // build the URL
        $url = $base['scheme'] . '://';
        if (!empty($base['user'])) {
            $url .= $base['user'];
            if (!empty($base['pass'])) {
                $url .= ':' . $base['pass'];
            }
            $url .= '@';
        }
        $url .= $base['host'];
        if (!empty($base['port'])) {
            $url .= ':' . $base['port'];
        }
        return $url . $path . $query . $fragment;
    }

    /**
     * Remove "." and ".." segments from a path.
     *
     * @access protected
     *
     * @param string $path The path to normalize
     *
     * @return string The normalized path
     */
    protected function normalizePath(string $path): string
    {
        $isAbsolute = str_starts_with($path, '/');
        $result = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if (!empty($result) && end($result) !== '..') {
                    array_pop($result);
                    continue;
                }
                if ($isAbsolute) {
                    continue;
                }
            }
            $result[] = $segment;
        }
        $normalized = implode('/', $result);
        if ($isAbsolute && !str_starts_with($normalized, '/')) {
            $normalized = '/' . $normalized;
        }
        return $normalized;
    }
}
