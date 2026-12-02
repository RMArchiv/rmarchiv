<?php

namespace App\Support;

final class ExternalEmbed
{
    public const DISCORD = 'https://discord.com/widget?id=269382903450959872&theme=dark';

    public static function youtube(?string $url): ?string
    {
        if (!$url || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $id = null;
        if ($host === 'youtu.be') {
            $id = substr($path, 1);
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (preg_match('~^/(?:embed|shorts|live)/([^/]+)$~D', $path, $matches)) {
                $id = $matches[1];
            }
        }

        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id)
            ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }
}
