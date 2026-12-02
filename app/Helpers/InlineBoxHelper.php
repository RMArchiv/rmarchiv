<?php

namespace App\Helpers;

use App\Models\Game;
use Illuminate\Support\Facades\Auth;

final class InlineBoxHelper
{
    /**
     * Render stored Markdown again at the trust boundary. Older stored HTML
     * predates the current CommonMark security settings; never trust it.
     */
    public static function markdownHtml(?string $markdown, ?string $legacyHtml = null): string
    {
        if ($markdown === null || $markdown === '') {
            return e(strip_tags($legacyHtml ?? ''));
        }

        return (string) \Markdown::convert($markdown);
    }

    /** Plain, bounded teasers do not expand game embeds or output article HTML. */
    public static function plainExcerpt(?string $markdown, ?string $legacyHtml = null, int $limit = 180): string
    {
        $html = self::markdownHtml($markdown, $legacyHtml);
        $html = preg_replace('/<\/(?:p|div|li|h[1-6]|blockquote|pre|tr)>|<br\s*\/?>/i', ' ', $html);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? '';
        return \Illuminate\Support\Str::limit(trim($plain), $limit, '…');
    }

    /**
     * Expand legacy markup only in text, not in HTML attributes, links or code.
     * CommonMark produces escaped text and attributes before this step.
     */
    public static function renderMarkdown(?string $markdown, ?string $legacyHtml = null, bool $gameBoxes = true): string
    {
        $html = self::markdownHtml($markdown, $legacyHtml);
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $skip = 0;
        $boxes = [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                if (preg_match('/^<(a|code|pre)(?:\s|>)/i', $part)) {
                    $skip++;
                } elseif (preg_match('/^<\/(a|code|pre)>/i', $part)) {
                    $skip = max(0, $skip - 1);
                }
                if ($part === '<blockquote>') {
                    $parts[$index] = '<blockquote class="blockquote">';
                }
                continue;
            }
            if ($skip > 0) {
                continue;
            }

            $parts[$index] = preg_replace_callback(
                '/\[color=([^\]\r\n]{1,80})\]([^\r\n]*?)\[\/color\]|~~([^\r\n]+?)~~|:([0-9]{1,10}):/i',
                static function (array $match) use ($gameBoxes, &$boxes): string {
                    if ($match[1] !== '') {
                        $color = trim($match[1]);
                        // No arbitrary CSS, quotes, semicolons, URLs or functions.
                        if (!preg_match('/\A(?:#[0-9a-f]{3}|#[0-9a-f]{4}|#[0-9a-f]{6}|#[0-9a-f]{8}|[a-z]{1,24})\z/i', $color)) {
                            return $match[0];
                        }
                        return '<span style="color: '.e($color).';">'.$match[2].'</span>';
                    }
                    if (($match[3] ?? '') !== '') {
                        return '<s>'.$match[3].'</s>';
                    }
                    if (!$gameBoxes || count($boxes) >= 30 && !array_key_exists($match[4], $boxes)) {
                        return $match[0];
                    }

                    $id = $match[4];
                    if (!array_key_exists($id, $boxes)) {
                        $user = Auth::user();
                        $game = Game::whereKey($id)->visibleTo($user)
                            ->withCatalogRows()
                            ->first();
                        $boxes[$id] = $game ? view('_partials.inline_gamebox', ['game' => $game])->render() : $match[0];
                    }
                    return $boxes[$id];
                },
                $part
            );
        }

        return implode('', $parts);
    }
}
