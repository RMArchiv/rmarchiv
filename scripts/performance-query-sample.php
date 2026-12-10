<?php
// CLI-only aggregate query probe. No SQL statements, bindings or response bodies are printed.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$paths = ['/', '/games', '/games?tag_q=RPG&include_subtags=1', '/games?letter=A&year_from=2000&year_to=2026&file_available=1&min_rating=0', '/search/title/asc/Mond', '/search/title/asc/rpg', '/search/relevance/asc/rpg', '/search/relevance/asc/Mond', '/developer', '/makers', '/resources',
    '/awards', '/board', '/board/cat/1', '/stats', '/faq', '/tags', '/login', '/games/2759', '/games/999999999'];
$path = $argv[1] ?? '';
if (!in_array($path, $paths, true)) {
    fwrite(STDERR, "Only fixed DEV guest routes are allowed.\n");
    exit(1);
}
$options = array_slice($argv, 2);
if (array_diff($options, ['--explain', '--timings', '--head']) || (in_array('--head', $options, true) && $path !== '/games/2759')) {
    fwrite(STDERR, "Invalid probe option or HEAD route.\n");
    exit(1);
}
$method = in_array('--head', $options, true) ? 'HEAD' : 'GET';
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$request = Request::create('https://dev.rmarchiv.de'.$path, $method, [], [], [], [
    'HTTP_ACCEPT_LANGUAGE' => 'de',
    'HTTP_USER_AGENT' => 'RMArchiv DEV query baseline',
    'REMOTE_ADDR' => '127.0.0.1',
]);
$app->instance('request', $request);
$kernel->bootstrap();
if (config('app.url') !== 'https://dev.rmarchiv.de'
    || config('database.connections.mysql.host') !== 'mariadb') {
    fwrite(STDERR, "DEV runtime guard failed.\n");
    exit(1);
}
$count = 0;
$sqlMs = 0.0;
$shapes = [];
$explain = in_array('--explain', $options, true);
$timings = in_array('--timings', $options, true);
$selects = [];
$duration = [];
DB::listen(function ($query) use (&$count, &$sqlMs, &$shapes, &$selects, &$duration, $explain, $timings) {
    $count++;
    $sqlMs += $query->time;
    $key = hash('sha256', $query->sql);
    $shapes[$key] = ($shapes[$key] ?? 0) + 1;
    if ($timings) {
        // Fixed classes and hashes only: never print SQL text or bindings.
        $kind = match (true) {
            preg_match('/^select count\\(\\*\\) as (?:aggregate|`aggregate`) from `games`/i', $query->sql) === 1 => 'game-count',
            preg_match('/^select .*? from `games`/is', $query->sql) === 1 && str_contains($query->sql, 'similarity_score') => 'related-games',
            preg_match('/^select max\\(`views`\\) as (?:aggregate|`aggregate`) from `games`/i', $query->sql) === 1 => 'game-views-max',
            preg_match('/^select .*? from `games`/is', $query->sql) === 1 => 'game-read',
            preg_match('/^select exists\\(/i', $query->sql) === 1 => 'exists',
            preg_match('/^select .*? from `player_indexjson`/is', $query->sql) === 1 => 'player-index',
            preg_match('/^select .*? from `activity_log`/is', $query->sql) === 1 => 'history',
            preg_match('/^select .*? from `comments`/is', $query->sql) === 1 => 'comments',
            preg_match('/^select .*? from `sessions`/is', $query->sql) === 1 => 'session-read',
            preg_match('/^(?:update|insert into) `sessions`/i', $query->sql) === 1 => 'session-write',
            preg_match('/^update `games`/i', $query->sql) === 1 => 'game-view-write',
            preg_match('/^select .*? from `logos`/is', $query->sql) === 1 => 'header-logo',
            preg_match('/^select .*? from `screenshots`/is', $query->sql) === 1 => 'screenshots',
            preg_match('/^select .*? from `games_files`/is', $query->sql) === 1 => 'game-files',
            default => 'other',
        };
        $duration[$key] ??= ['kind'=>$kind,'count'=>0,'ms'=>0.0];
        $duration[$key]['count']++;
        $duration[$key]['ms'] += $query->time;
    }
    if ($explain && count($selects) < 8 && $query->connectionName === 'mysql'
        && preg_match('/^\s*select\b/i', $query->sql)
        && preg_match('/\b(?:from|join)\s+`(?:games|games_files|developer|board_cats|board_threads|board_posts|award_cats|tag_relations|tags)`/i', $query->sql)) {
        $selects[$key] ??= [$query->sql, $query->bindings];
    }
});
$start = hrtime(true);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
$status = $response->getStatusCode();
$expected = $path === '/games/999999999' ? 404 : 200;
echo json_encode([
    'path' => $path,
    'method' => $method,
    'status' => $status,
    'queries' => $count,
    'sql_ms' => round($sqlMs, 2),
    'distinct_query_shapes' => count($shapes),
    'largest_repeat_count' => $shapes ? max($shapes) : 0,
    'kernel_ms' => round((hrtime(true) - $start) / 1e6, 2),
], JSON_THROW_ON_ERROR).PHP_EOL;
if ($timings) {
    uasort($duration, static fn ($a,$b) => $b['ms'] <=> $a['ms']);
    $top = [];
    foreach (array_slice($duration, 0, 8, true) as $shape => $entry) {
        $top[] = ['shape'=>substr($shape,0,12),'kind'=>$entry['kind'],'count'=>$entry['count'],'ms'=>round($entry['ms'],2)];
    }
    echo json_encode(['top_query_timings'=>$top], JSON_THROW_ON_ERROR).PHP_EOL;
}
// Plain EXPLAIN only, never ANALYZE. No SQL or bindings in output.
if ($explain && $status === $expected) {
    foreach ($selects as $shape => [$sql, $bindings]) {
        $rows = DB::connection('mysql')->select('EXPLAIN '.$sql, $bindings);
        echo json_encode(['shape' => substr($shape, 0, 12), 'plan' => array_map(static fn ($row) => [
            'table' => $row->table ?? null, 'type' => $row->type ?? null,
            'key' => $row->key ?? null, 'rows_estimate' => $row->rows ?? null,
            'extra' => $row->Extra ?? null,
        ], $rows)], JSON_THROW_ON_ERROR).PHP_EOL;
    }
}
exit($status === $expected ? 0 : 1);
