<?php
declare(strict_types=1);

namespace Isklad\MyorderCartWidgetMiddleware\ApiClient;

/**
 * Builds the url of a backend the middleware forwards a browser's request to.
 *
 * The uri and the query come from the browser, and the request is sent with the e-shop's access token. So the url
 * must never leave the configured backend: `https://backend.tld` . `@attacker.tld/x` would send the token to
 * attacker.tld.
 */
final class ApiUrl
{
    /**
     * @param string[] $allowedUriPrefixes the only parts of the backend the browser may reach, i.e. `/api/sys/`
     * @return string|null null when the uri or the query is not allowed
     */
    public static function build(string $domain, string $uri, string $query, array $allowedUriPrefixes): ?string
    {
        $domain = rtrim($domain, '/');
        if (!self::isUriAllowed($uri)
            || !self::hasAllowedPrefix($uri, $allowedUriPrefixes)
            || !self::isQueryAllowed($query)
        ) {
            return null;
        }
        $url = $domain . $uri;
        if ('' !== $query) {
            $url .= '?' . $query;
        }

        return self::isSameOrigin($domain, $url) ? $url : null;
    }

    /**
     * An absolute path of plain segments: `/api/sys/shop/1`. A comma is allowed for lists of ids: `/delivery-option/14,327,681/`.
     */
    private static function isUriAllowed(string $uri): bool
    {
        if (1 !== preg_match('#^(/[A-Za-z0-9._~,-]+)+/?$#D', $uri)) {
            return false;
        }
        foreach (explode('/', $uri) as $segment) {
            if ('.' === $segment || '..' === $segment) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string[] $allowedUriPrefixes
     */
    private static function hasAllowedPrefix(string $uri, array $allowedUriPrefixes): bool
    {
        foreach ($allowedUriPrefixes as $prefix) {
            if ('' !== $prefix && 0 === strpos($uri, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Printable ASCII without a fragment, whitespace, quotes or backslash.
     */
    private static function isQueryAllowed(string $query): bool
    {
        return '' === $query || 1 === preg_match('/^[A-Za-z0-9._~!$&\'()*+,;=:@\/?%\[\]-]+$/D', $query);
    }

    /**
     * The last line of defence: whatever the url is made of, it must point to the backend.
     */
    private static function isSameOrigin(string $domain, string $url): bool
    {
        $expected = parse_url($domain);
        $actual = parse_url($url);
        if (!is_array($expected) || !is_array($actual) || empty($expected['host'])) {
            return false;
        }
        if (isset($actual['user']) || isset($actual['pass'])) {
            return false;
        }

        return ($actual['scheme'] ?? '') === ($expected['scheme'] ?? '')
            && ($actual['host'] ?? '') === $expected['host']
            && ($actual['port'] ?? null) === ($expected['port'] ?? null);
    }
}
