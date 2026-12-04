<?php

declare(strict_types=1);

// Synthetic test subprocess only, using the same isolation checks as PHPUnit.
require dirname(__DIR__).'/bootstrap.php';

$case = new class('collection-concurrency-fixture') extends \Tests\TestCase {};
$app = $case->createApplication();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Notification::fake();

use App\Models\User;
use App\Services\CollectionItems;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if ($argc !== 6 || !in_array($argv[1],['add','move'],true)
    || !ctype_digit($argv[2]) || !ctype_digit($argv[3]) || !ctype_digit($argv[4])) {
    exit(2);
}
$actor = User::findOrFail((int)$argv[2]);
if ($actor->name !== 'collection-concurrency-fixture') exit(3);
$list = DB::table('user_lists')->where('id',(int)$argv[3])->first();
if (!$list || (int)$list->user_id !== (int)$actor->id || $list->title !== 'Synthetic concurrency fixture') exit(4);
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
echo 'connection:'.DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id.PHP_EOL;
fflush(STDOUT);

try {
    $service = $app->make(CollectionItems::class);
    if ($argv[1] === 'add') {
        $service->add($actor,(int)$argv[3],(int)$argv[4]);
    } else {
        $service->move($actor,(int)$argv[3],(int)$argv[4],'up',$argv[5]);
    }
    echo "result:200\n";
} catch (HttpExceptionInterface $exception) {
    echo 'result:'.$exception->getStatusCode().PHP_EOL;
}
