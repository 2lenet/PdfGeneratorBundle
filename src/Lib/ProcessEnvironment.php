<?php

namespace Lle\PdfGeneratorBundle\Lib;

/**
 * Environment of the external programs (crudit, Typst): only what they need to run. Without it, Symfony Process gives
 * them the whole environment of the application, with its secrets (DATABASE_URL, APP_SECRET, API keys…).
 */
final class ProcessEnvironment
{
    /** Variables passed on: program lookup, home and cache (fonts, packages), locale, time zone, temporary folder. */
    public const ALLOWED = ['PATH', 'HOME', 'LANG', 'LC_ALL', 'LC_CTYPE', 'TZ', 'TMPDIR', 'XDG_CACHE_HOME', 'XDG_CONFIG_HOME', 'XDG_DATA_HOME', 'TYPST_FONT_PATHS', 'TYPST_PACKAGE_CACHE_PATH', 'TYPST_PACKAGE_PATH',
        // behind a proxy, Typst downloads its packages through it. Not HTTP_PROXY: in a CGI/FPM request the "Proxy" header of
        // the client becomes HTTP_PROXY (httpoxy); the lowercase name cannot come from a header
        'HTTPS_PROXY', 'https_proxy', 'http_proxy', 'ALL_PROXY', 'all_proxy', 'NO_PROXY', 'no_proxy', 'SSL_CERT_FILE', 'SSL_CERT_DIR'];

    /**
     * Value for the $env argument of Process: false removes a variable of the current environment.
     *
     * @param array<string, string> $current environment to filter (default: the one of the process)
     *
     * @return array<string, string|false>
     */
    public static function minimal(?array $current = null): array
    {
        $current ??= array_merge(getenv(), array_filter($_ENV, 'is_string'), array_filter($_SERVER, 'is_string'));

        $env = [];
        foreach (array_keys($current) as $name) {
            if (!in_array($name, self::ALLOWED, true)) {
                $env[(string)$name] = false;
            }
        }

        return $env;
    }
}
