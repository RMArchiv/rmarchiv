<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Models\User;
use App\Support\BoardUnread;
use Illuminate\Support\Facades\DB;

$case = new class('forum-read-concurrency-fixture') extends \Tests\TestCase {};
$case->createApplication();
if ($argc !== 4 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])
    || !preg_match('/\A[0-9]+(?:,[0-9]+){0,24}\z/', $argv[3])) exit(2);
$actor = User::findOrFail((int)$argv[1]);
if ($actor->name !== 'forum-read-concurrency-fixture') exit(3);
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
echo 'connection:'.DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id.PHP_EOL;
fflush(STDOUT);
BoardUnread::markPage($actor->id, (int)$argv[2], explode(',', $argv[3]));
echo 'result:ok'.PHP_EOL;
