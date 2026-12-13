<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Models\User;
use App\Services\LostGameRetentionBatch;
use App\Services\P04Privacy;
use Illuminate\Support\Facades\DB;

$case=new class('retention-concurrency-fixture') extends \Tests\TestCase {};
$app=$case->createApplication();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Notification::fake();

if ($argc!==5 || !in_array($argv[1],['batch','p04'],true)
    || !ctype_digit($argv[2]) || !ctype_digit($argv[3])
    || !preg_match('/\A[a-f0-9]{64}\z/',$argv[4])) exit(2);
$actor=User::findOrFail((int)$argv[2]);
if ($actor->name!=='retention-concurrency-preserved') exit(3);
config(['preservation.lost_game_retention_enabled'=>true,'backup.profile_enabled'=>false,
    'backup.restore_epoch'=>hash('sha256','retention-concurrency-test')]);
\Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
echo 'connection:'.DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id.PHP_EOL;
fflush(STDOUT);

try {
    if ($argv[1]==='batch') {
        $receipt=app(LostGameRetentionBatch::class)->run('2026-12-13',1,(int)$argv[3],$argv[4]);
        echo 'result:batch:'.$receipt['redacted'].PHP_EOL;
    } else {
        echo 'result:p04:'.app(P04Privacy::class)->erase($actor,0).PHP_EOL;
    }
} catch (RuntimeException $error) {
    if ($argv[1]!=='batch' || $error->getMessage()!=='Retention journal head changed.') throw $error;
    echo "result:stale\n";
}
