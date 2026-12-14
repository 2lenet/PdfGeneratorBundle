<?php

namespace Lle\PdfGeneratorBundle\Lib;

use Symfony\Component\HttpFoundation\Request;

/** Addresses of the application given by the browser (Referer, back parameter) that can be redirected to or shown as a link. */
final class SameSiteUrl
{
    /**
     * $url if it is a path of the application, or an http(s) URL of the same host and port as the request; otherwise
     * null: no other site, no javascript: URL, no control character, no backslash.
     */
    public static function check(Request $request, ?string $url): ?string
    {
        if ($url === null || $url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? null : $url;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return strtolower($parts['host'] ?? '') === strtolower($request->getHost()) && $port === (int)$request->getPort() ? $url : null;
    }

    /** Previous page (Referer) if it is on this site, otherwise the home page. */
    public static function back(Request $request): string
    {
        return self::check($request, $request->headers->get('referer')) ?? '/';
    }
}
