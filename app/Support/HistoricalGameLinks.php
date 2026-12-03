<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;

final class HistoricalGameLinks
{
    /** No network access or mutation: validate only the stored URL's shape. */
    public static function httpUrl(?string $value): ?string
    {
        $url = trim($value ?? '', ' ');
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }
        // Historical www-only entries were recorded without a scheme.
        if (str_starts_with(strtolower($url), 'www.')) {
            $url = 'http://'.$url;
        }
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $host = strtolower($parts['host']);
        // Reject local/special hostnames and ambiguous numeric host notation.
        if (!str_contains($host,'.') || str_ends_with($host,'.local') || str_ends_with($host,'.localhost')
            || str_ends_with($host,'.internal') || str_ends_with($host,'.lan')
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }
        if (filter_var($host,FILTER_VALIDATE_IP)) {
            if (!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        } elseif (!preg_match('/\.[a-z][a-z0-9-]*\z/i',$host)) {
            return null;
        }
        return $url;
    }

    public static function forGame(Game $game): array
    {
        $links = [];
        foreach (['website'=>$game->website_url,'makerpendium'=>$game->makerpendium_article] as $kind=>$value) {
            if ($value !== null && trim((string)$value) !== '') {
                $links[$kind] = self::httpUrl((string)$value);
            }
        }
        if ($game->atelier_id) {
            $id = (string) $game->atelier_id;
            $links['atelier'] = ctype_digit($id) && (int)$id > 0
                ? 'http://www.rpg-atelier.net/index.php?site=showgame&gid='.$id : null;
        }
        return $links;
    }
}
