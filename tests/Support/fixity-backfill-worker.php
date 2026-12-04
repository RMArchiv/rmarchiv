<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
$case = new class('fixity-backfill-worker') extends \Tests\TestCase {};
$app = $case->createApplication();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Notification::fake();
config(['preservation.fixity_enabled'=>true]);
config(['filesystems.disks.local.root'=>storage_path('framework/testing/disks/fixity-process')]);
\Illuminate\Support\Facades\Storage::forgetDisk('local');
if ($argc!==2) exit(2);
echo 'connection:'.\Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
fflush(STDOUT);
try {
    exit($app->make(\Illuminate\Contracts\Console\Kernel::class)->call('archive:backfill-fixity',['run'=>$argv[1],'--limit'=>'1'],new \Symfony\Component\Console\Output\ConsoleOutput()));
} catch (\Throwable $e) {
    fwrite(STDERR, 'Backfill interrupted'.PHP_EOL);
    exit(1);
}
