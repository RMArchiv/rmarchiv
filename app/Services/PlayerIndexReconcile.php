<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * An explicitly confirmed, narrowly scoped repair of an existing EasyRPG
 * index. Never remove a row, change a key/member, or infer a member from case.
 */
final class PlayerIndexReconcile
{
    public function __construct(private PlayerIndexBuilder $builder)
    {
    }

    public function reconcile(int $id, ?string $confirmation = null, bool $retainNative = false): array
    {
        if ($confirmation !== null && !preg_match('/\A[0-9a-f]{64}\z/', $confirmation)) {
            throw new PlayerIndexRejected('Invalid reconciliation confirmation.');
        }

        return $this->builder->withValidatedIndex($id, function ($file, string $path, array $expected, string $digest, array $inventory) use ($id, $confirmation, $retainNative) {
            if ((int) $file->game->maker_id === 6) {
                throw new PlayerIndexRejected('MV indexes require separate root review.');
            }
            $existing = DB::table('player_indexjson')->where('gamefile_id', $id)
                ->orderBy('id')->lockForUpdate()->limit(20001)->get(['id', 'key', 'value', 'filename'])
                ->map(fn ($row) => (array) $row)->all();
            if (count($existing) > 20000 || !$existing) {
                throw new PlayerIndexRejected('An existing bounded index is required; use new-index apply otherwise.');
            }

            $plan = $this->plan($expected, $existing, $retainNative ? $inventory : []);
            if (count($existing)+count($plan['inserts']) > 20000) {
                throw new PlayerIndexRejected('Reconciled index exceeds entry limit.');
            }
            if ($plan['blocked'] > 0) {
                if ($confirmation !== null) {
                    throw new PlayerIndexRejected('Index is ambiguous; no reconciliation permitted.');
                }
                return ['state'=>'reconcile-blocked', 'entries'=>count($expected),
                    'existing'=>count($existing), 'blocked'=>$plan['blocked']];
            }

            // Include the complete original bytes and exact ordered rows/IDs
            // in the token. No filenames or paths are returned to the caller.
            $token = hash('sha256', json_encode([
                'version'=>2, 'retain_native'=>$retainNative, 'file'=>$id, 'game'=>(int) $file->game_id,
                'maker'=>(int) $file->game->maker_id, 'archive'=>$digest,
                'existing'=>$existing, 'expected'=>$expected,
            ], JSON_THROW_ON_ERROR));
            $result = ['state'=>'reconcile-ready', 'entries'=>count($expected),
                'existing'=>count($existing), 'update_values'=>count($plan['updates']),
                'insert_missing'=>count($plan['inserts']), 'retained_native'=>$plan['retained_native'], 'confirmation'=>$token];

            if ($confirmation === null) {
                return $result;
            }
            if (!hash_equals($token, $confirmation)) {
                throw new PlayerIndexRejected('Reconciliation confirmation is stale; preview again.');
            }
            foreach ($plan['updates'] as $rowId => $value) {
                $changed = DB::table('player_indexjson')->where('gamefile_id', $id)->where('id', $rowId)
                    ->update(['value'=>$value, 'updated_at'=>now()]);
                if ($changed !== 1) {
                    throw new PlayerIndexRejected('Index changed during reconciliation.');
                }
            }
            foreach (array_chunk($plan['inserts'], 200) as $chunk) {
                DB::table('player_indexjson')->insert(array_map(fn ($row) => [
                    ...$row, 'gamefile_id'=>$id, 'created_at'=>now(), 'updated_at'=>now(),
                ], $chunk));
            }
            unset($result['confirmation']);
            $result['state'] = $plan['updates'] || $plan['inserts'] ? 'reconciled' : 'unchanged';
            return $result;
        }, true, $retainNative);
    }

    private function plan(array $expected, array $existing, array $inventory): array
    {
        $byKey = [];
        foreach ($expected as $row) {
            $byKey[$row['key']] = $row;
        }
        $native = [];
        if ($inventory) {
            // Derive the exact, case-sensitive root from the canonical LDB
            // member, never from an untrusted legacy key or path.
            foreach ($expected as $row) {
                if ($row['key'] === '.\\/rpg_rt.ldb') {
                    $prefix = substr($row['filename'],0,-strlen('rpg_rt.ldb'));
                    foreach ($inventory as $member=>$entry) {
                        if (!$entry['directory'] && $entry['size'] <= 64 * 1024 * 1024
                            && str_starts_with((string) $member,$prefix)
                            && in_array(strtolower(substr((string) $member,strlen($prefix))),['rpg_rt.exe','harmony.dll'],true)) {
                            $native[$member] = strtolower(substr((string) $member,strlen($prefix)));
                        }
                    }
                    break;
                }
            }
        }
        $seen = [];
        $seenNative = [];
        $updates = [];
        $retained = 0;
        $blocked = 0;
        foreach ($existing as $row) {
            $key = $row['key'];
            if (isset($seen[$key])) {
                $blocked++;
                continue;
            }
            $seen[$key] = true;
            if (!isset($byKey[$key])) {
                $member = $row['filename'];
                $basename = is_string($member) ? ($native[$member] ?? null) : null;
                // The old harmony.dll array_search(0) bug omitted "./".
                $normalizedKey = $this->normalized($key);
                $allowedKeys = $basename === 'harmony.dll' ? ['harmony.dll','./harmony.dll'] : ['./rpg_rt.exe'];
                if ($basename === null || isset($seenNative[$basename])
                    || !in_array($normalizedKey,$allowedKeys,true)
                    || $this->normalized($row['value']) !== $normalizedKey) {
                    $blocked++;
                    continue;
                }
                $seenNative[$basename] = true;
                $retained++;
                continue;
            }
            $target = $byKey[$key];
            // Existing numeric IDs must continue to refer to the exact same
            // original ZIP member. Key variants, aliases and extras are never
            // silently removed or reassigned.
            if ($row['filename'] !== $target['filename']) {
                $blocked++;
                continue;
            }
            if ($row['value'] === $target['value']) {
                continue;
            }
            // EasyRPG index.json uses key=>ID, not value. Only a value with
            // equivalent spelling is eligible; MV uses value as a real path.
            if ($this->normalized($row['value']) !== $this->normalized($target['value'])) {
                $blocked++;
                continue;
            }
            $updates[$row['id']] = $target['value'];
        }
        $inserts = [];
        foreach ($byKey as $key => $row) {
            if (!isset($seen[$key])) {
                $inserts[] = $row;
            }
        }
        return ['blocked'=>$blocked, 'updates'=>$updates, 'inserts'=>$inserts, 'retained_native'=>$retained];
    }

    private function normalized(string $value): string
    {
        return mb_strtolower(str_replace('\\/', '/', $value), 'UTF-8');
    }
}
