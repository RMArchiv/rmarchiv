<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as BaseVerifier;

class VerifyCsrfToken extends BaseVerifier
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        // These two integrations authenticate with service credentials, not browser cookies.
        'tako/downlbla',
        'tlg/webhook',
    ];

    // Laravel 13 may accept a same-origin Fetch Metadata header without a token.
    // Preserve RMArchiv's existing token requirement for all protected mutations.
    protected function hasValidOrigin($request)
    {
        return false;
    }

    protected function newCookie($request, $config)
    {
        if (!($config['isolated'] ?? false)) {
            return parent::newCookie($request, $config);
        }

        return new \Symfony\Component\HttpFoundation\Cookie(
            '__Host-rmarchiv-dev-xsrf',
            $request->session()->token(),
            $this->availableAt(60 * $config['lifetime']),
            '/', null, true, false, false, 'lax'
        );
    }
}
