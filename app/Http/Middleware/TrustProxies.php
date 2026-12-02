<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    protected function proxies()
    {
        return array_values(array_filter((array) config('trustedproxy.proxies', []),
            fn ($ip) => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false));
    }

    protected function setTrustedProxyIpAddresses(Request $request)
    {
        // Bypass the framework's wildcard/REMOTE_ADDR and hosting fallbacks.
        $request::setTrustedProxies($this->proxies(), $this->headers());
    }

    protected function headers()
    {
        if (config('session.isolated')) {
            // Traefik preserves the original Host. Do not accept an alternate
            // forwarded host/port/prefix; only scheme and client IP are needed.
            return Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;
        }

        return Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO;
    }
}
