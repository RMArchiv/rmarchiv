<?php

declare(strict_types=1);

namespace Tests\Support;

/** Obtain the actual launch capability through the private Player GET. */
trait EasyRpgTrackingHeaders
{
    private function trackingHeaders(array $game): array
    {
        $response=$this->get('/player/'.$game['file'].'/play')->assertOk();
        $this->assertSame(1,preg_match('/data-launch-token="([^"]+)"/',$response->getContent(),$match));
        // Laravel's in-process JSON test client does not retain browser cookies by default.
        $cookie=$response->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(),$cookie->getValue())->withCredentials();
        return ['X-RM-Playtime-Launch'=>html_entity_decode($match[1],ENT_QUOTES,'UTF-8')];
    }
}
