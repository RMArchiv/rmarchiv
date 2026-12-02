<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

return [

    /*
     * Use this setting to enable the cookie consent dialog.
     */
    'enabled'     => env('COOKIE_CONSENT_ENABLED', true),

    /*
     * The name of the cookie in which we store if the user
     * has agreed to accept the conditions.
     */
    'cookie_name' => \App\Support\SiteEnvironment::isDevelopmentUrl((string) env('APP_URL', ''))
        ? '__Host-rmarchiv-dev-consent' : 'rmarchiv_cookie_consent',
];
