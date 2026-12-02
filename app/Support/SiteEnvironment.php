<?php

namespace App\Support;

use Illuminate\Http\Request;

final class SiteEnvironment
{
    public static function isDevelopmentUrl(string $url): bool
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST)) === 'dev.rmarchiv.de';
    }

    /** Only an explicitly configured production installation is indexable. */
    public static function isPublic(Request $request): bool
    {
        $origin = self::origin();
        try {
            return app()->environment('production')
                && !config('app.debug')
                && in_array(parse_url($origin ?? '', PHP_URL_HOST), ['rmarchiv.de', 'www.rmarchiv.de'], true)
                && in_array(strtolower($request->getHost()), ['rmarchiv.de', 'www.rmarchiv.de'], true);
        } catch (\Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException) {
            return false;
        }
    }

    public static function canonical(Request $request): ?string
    {
        $origin = self::origin();
        // Never derive the canonical origin from a forwarded or client Host.
        // Query strings can contain credentials; don't publish them in metadata.
        return $origin === null ? null : $origin.$request->getPathInfo();
    }

    private static function origin(): ?string
    {
        $url = parse_url((string) config('app.url'));
        if (!$url || !in_array($url['scheme'] ?? '', ['http', 'https'], true)
            || empty($url['host']) || isset($url['user']) || isset($url['pass'])
            || isset($url['query']) || isset($url['fragment'])) {
            return null;
        }
        $port = isset($url['port']) && !in_array($url['port'], [80, 443], true)
            ? ':'.$url['port'] : '';

        return 'https://'.strtolower($url['host']).$port;
    }
}
