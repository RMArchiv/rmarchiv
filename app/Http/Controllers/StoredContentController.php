<?php

namespace App\Http\Controllers;

use App\Models\Resource;
use App\Services\ArchiveDownload;

/**
 * Compatibility URLs for intentionally public attachments and published resources.
 * Never map the whole storage disk into the web root.
 */
final class StoredContentController extends Controller
{
    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_GIF => 'image/gif',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "sandbox; default-src 'none'",
    ];

    public function attachment(string $filename)
    {
        try {
            $readable=app(\App\Services\HistoricalMediaBindings::class)->readable($filename,\Auth::user());
        } catch (\Throwable) {
            // A missing/unreadable policy registry cannot make private URLs public.
            return response('',503,self::HEADERS);
        }
        abort_unless($readable,404);
        $path = app(ArchiveDownload::class)->path('attachments/'.$filename, 'attachments');
        return $this->image($path);
    }

    public function contentAttachment(string $filename)
    {
        $media = app(\App\Services\ContentAttachments::class);
        if (!$media->readable($filename, \Auth::user())) {
            return response('', 404, self::HEADERS);
        }
        $path = app(ArchiveDownload::class)->path($media::FOLDER.'/'.$filename, $media::FOLDER, $media::DISK);
        return $this->image($path);
    }

    public function messageAttachment(string $filename)
    {
        $media = app(\App\Services\MessageAttachments::class);
        if (!$media->readable($filename, \Auth::user())) {
            return response('', 404, self::HEADERS);
        }
        $path = app(ArchiveDownload::class)->path($media::FOLDER.'/'.$filename, $media::FOLDER, $media::DISK);
        return $this->image($path);
    }

    public function historicalMessageAttachment(string $key)
    {
        try {
            $copy=app(\App\Services\HistoricalMessageCopy::class)->forViewer(
                $key,\Auth::user(),app(\App\Services\HistoricalMediaBindings::class));
        } catch (\Throwable) {
            return response('',503,self::HEADERS);
        }
        if ($copy===null) return response('',404,self::HEADERS);
        return response($copy['bytes'],200,self::HEADERS+['Content-Type'=>$copy['mime']]);
    }

    public function resourcePreview(string $id, string $size)
    {
        return response(app(\App\Services\ResourceRasterPreview::class)->render($id, $size), 200,
            self::HEADERS + ['Content-Type' => 'image/png']);
    }

    public function resourceAudio(string $id)
    {
        $bytes = app(\App\Services\ResourceAudioPreview::class)->render($id);
        return response($bytes, 200, self::HEADERS + [
            'Content-Type' => 'audio/wav', 'Content-Length' => (string) strlen($bytes),
            'Accept-Ranges' => 'none',
        ]);
    }

    public function resource(string $filename)
    {
        $relative = 'resources/'.$filename;
        $resource = Resource::where('content_path', $relative)->where('content_type', '!=', 'url')->firstOrFail();
        abort_unless($resource->content_path === $relative, 404);
        $path = app(ArchiveDownload::class)->path($relative, 'resources');
        if (in_array($resource->content_type, ['image', 'imagefile'], true)) {
            return $this->image($path);
        }

        // All other resource types are downloads, not active same-origin content.
        $response = response()->download($path, null, self::HEADERS + ['Content-Type' => 'application/octet-stream']);
        $response->setPrivate();
        return $response;
    }

    private function image(string $path)
    {
        $info = @getimagesize($path);
        $mime = is_array($info) ? (self::IMAGE_TYPES[$info[2]] ?? null) : null;
        abort_unless($mime !== null && (new \finfo(FILEINFO_MIME_TYPE))->file($path) === $mime, 404);
        $response = response()->file($path, self::HEADERS + ['Content-Type' => $mime]);
        $response->setPrivate();
        return $response;
    }
}
