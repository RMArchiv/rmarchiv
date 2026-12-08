<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveDownload;
use Illuminate\Contracts\View\Factory;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\ResponseFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class BackupDownloadResponseTest extends TestCase
{
    public function test_private_backup_attachment_survives_http_preparation(): void
    {
        $path=tempnam(sys_get_temp_dir(),'rm-backup-header-');
        $this->assertIsString($path);
        try {
            $bytes='synthetic backup header regression';
            $this->assertSame(strlen($bytes),file_put_contents($path,$bytes));
            $request=Request::create('/tako/downlbla','POST');

            // Reproduce the framework default used by the former controller.
            $factory=new ResponseFactory($this->createStub(Factory::class),$this->createStub(Redirector::class));
            $old=$factory->download($path,'42',['Cache-Control'=>'private, no-store'])->prepare($request);
            // The test diagnostic is limited to boolean cache directives.
            $this->assertTrue($old->headers->hasCacheControlDirective('public'));
            $this->assertFalse($old->headers->hasCacheControlDirective('private'));
            $this->assertTrue($old->headers->hasCacheControlDirective('no-store'));

            $response=(new ArchiveDownload())->privateBackupAttachment($path,42);
            $response->prepare($request);
            $this->assertSame(200,$response->getStatusCode());
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->assertFalse($response->headers->hasCacheControlDirective('public'));
            $this->assertSame('attachment; filename=42',$response->headers->get('Content-Disposition'));
            $this->assertSame((string)strlen($bytes),$response->headers->get('Content-Length'));
            $this->assertSame(hash('sha256',$bytes),hash_file('sha256',$response->getFile()->getPathname()));
        } finally {
            unlink($path);
        }
    }
}
