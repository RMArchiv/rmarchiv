<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Resource;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Read-only, bounded text preview. All returned strings must be escaped by Blade. */
final class ResourceSourcePreview
{
    private const MAX_BYTES = 65536;
    private const MAX_LINES = 1000;
    private const KEYWORDS = [
        'rb' => 'class|module|def|end|if|elsif|else|unless|while|until|do|return|yield|begin|rescue|ensure|nil|true|false|self|require',
        'js' => 'class|function|const|let|var|if|else|for|while|return|new|throw|try|catch|finally|import|export|async|await|null|true|false|this',
        'lua' => 'local|function|end|if|then|elseif|else|for|while|do|repeat|until|return|nil|true|false|and|or|not|in',
    ];

    public static function candidate(?string $path, ?string $type, ?string $kind): bool
    {
        $filename = ResourceRasterPreview::filename($path);
        return $type === 'scripts' && $kind === 'archive' && $filename !== null
            && in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['txt','rb','js','lua'], true);
    }

    /** Return plain token data, never HTML. Unsupported files stay download-only. */
    public function preview(string $id): ?array
    {
        try {
            $resource = Resource::whereKey($id)->first(['id','type','content_type','content_path']);
            abort_unless($resource && self::candidate($resource->content_path, $resource->type, $resource->content_type),404);
            $path = app(ArchiveDownload::class)->path($resource->content_path,'resources');
            $handle = @fopen($path,'rb');
            abort_unless(is_resource($handle),404);
            try {
                $stat = fstat($handle);
                abort_unless(is_array($stat) && ($stat['mode'] & 0170000) === 0100000
                    && $stat['size'] > 0 && $stat['size'] <= self::MAX_BYTES,404);
                $text = @stream_get_contents($handle,self::MAX_BYTES+1);
                abort_unless(is_string($text) && strlen($text) === $stat['size'],404);
            } finally {
                fclose($handle);
            }
            abort_unless(mb_check_encoding($text,'UTF-8'),404);
            if (str_starts_with($text,"\xEF\xBB\xBF")) $text=substr($text,3);
            // Reject nonprinting controls, including bidi overrides and zero-width format characters.
            abort_if($text === '' || preg_match('/[^\P{C}\t\r\n]/u',$text) !== 0,404);
            $text = str_replace(["\r\n","\r"],"\n",$text);
            abort_if(substr_count($text,"\n") + 1 > self::MAX_LINES,404);
            $extension = strtolower(pathinfo($resource->content_path,PATHINFO_EXTENSION));
            $keywords = self::KEYWORDS[$extension] ?? null;
            // Deliberately lexical, not a parser. No interpreter or executable output.
            $parts = $keywords === null ? [$text] : preg_split('/(\b(?:'.$keywords.')\b)/u',$text,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);
            if (!is_array($parts) || count($parts)>4096) $parts=[$text];
            return ['extension'=>$extension,'tokens'=>array_map(fn($part)=>[
                'text'=>$part,'keyword'=>$keywords !== null && preg_match('/\A(?:'.$keywords.')\z/u',$part)===1,
            ],$parts)];
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()!==404) throw $e;
            return null;
        }
    }
}
