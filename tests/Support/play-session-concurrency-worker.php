<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Models\User;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Services\ManualPlaytime;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$case = new class('play-session-concurrency-fixture') extends \Tests\TestCase {};
$app = $case->createApplication();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Notification::fake();

if ($argc !== 8 || !ctype_digit($argv[2]) || !ctype_digit($argv[6]) || !ctype_digit($argv[7])) exit(2);
$actor = User::findOrFail((int)$argv[2]);
if (!in_array($actor->name,['play-session-concurrency-fixture','play-session-concurrency-fixture-start','play-session-concurrency-fixture-manual','play-session-concurrency-fixture-event','play-session-concurrency-fixture-erase','play-session-concurrency-fixture-p04-save'],true)) exit(3);
config(['library.enabled'=>true,'playtime.enabled'=>true]);
\Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::createFromTimestamp((int)$argv[7]));
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
echo 'connection:'.DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id.PHP_EOL;
fflush(STDOUT);

try {
    $service=$app->make(PlaySessions::class);
    if ($argv[1]==='start' && ctype_digit($argv[4]) && ctype_digit($argv[5])) {
        $result=$service->start($actor,(int)$argv[4],(int)$argv[5],$argv[3]);
    } elseif ($argv[1]==='event') {
        $result=$service->event($actor,$argv[3],(int)$argv[6],$argv[4]);
    } elseif ($argv[1]==='erase' && ctype_digit($argv[4])) {
        $result=['generation'=>$app->make(PlaytimePrivacy::class)->erase($actor,(int)$argv[4])];
    } elseif ($argv[1]==='manual' && ctype_digit($argv[4]) && ctype_digit($argv[5])) {
        $result=$app->make(ManualPlaytime::class)->replace($actor,(int)$argv[4],['seconds'=>(int)$argv[5],'revision'=>(int)$argv[6]]);
    } elseif ($argv[1]==='p04-save' && ctype_digit($argv[4])) {
        $result=['saved'=>$app->make(\App\Services\SavegameWrites::class)->store($actor,(int)$argv[4],[1=>'synthetic parallel save'])];
    } elseif ($argv[1]==='p04-erase' && ctype_digit($argv[4])) {
        $result=['generation'=>$app->make(\App\Services\P04Privacy::class)->erase($actor,(int)$argv[4])];
    } else {
        exit(4);
    }
    echo 'result:200:'.json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (HttpExceptionInterface $e) {
    echo 'result:'.$e->getStatusCode().':{}'.PHP_EOL;
}
