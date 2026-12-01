<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * An explicitly confirmed, narrowly scoped repair of an existing EasyRPG
 * index. Never remove a row, change a key/member, or infer a member from case.
 */
final class PlayerIndexReconcile
{
    private const GRAPHIC_SOURCE_EXTENSIONS = ['psd','psp','pspimage','xcf','pdn','ase','aseprite'];

    public function __construct(private PlayerIndexBuilder $builder)
    {
    }

    public function reconcile(int $id, ?string $confirmation = null, bool $retainNative = false, bool $retainCollisionChoice = false, bool $retainCollisionSet = false, bool $retainGraphicSources = false): array
    {
        if ($retainCollisionChoice && $retainCollisionSet) {
            throw new PlayerIndexRejected('Collision retention modes are mutually exclusive.');
        }
        if ($confirmation !== null && !preg_match('/\A[0-9a-f]{64}\z/', $confirmation)) {
            throw new PlayerIndexRejected('Invalid reconciliation confirmation.');
        }

        return $this->builder->withValidatedIndex($id, function ($file, string $path, array $expected, string $digest, array $inventory) use ($id, $confirmation, $retainNative, $retainCollisionChoice, $retainCollisionSet, $retainGraphicSources) {
            if ((int) $file->game->maker_id === 6) {
                throw new PlayerIndexRejected('MV indexes require separate root review.');
            }
            $existing = DB::table('player_indexjson')->where('gamefile_id', $id)
                ->orderBy('id')->lockForUpdate()->limit(20001)->get(['id', 'key', 'value', 'filename'])
                ->map(fn ($row) => (array) $row)->all();
            if (count($existing) > 20000 || !$existing) {
                throw new PlayerIndexRejected('An existing bounded index is required; use new-index apply otherwise.');
            }

            $collisionCount = 0;
            $retained = [];
            $candidates = $expected;
            if ($retainCollisionChoice || $retainCollisionSet) {
                [$expected, $collisionCount, $unresolved, $collisionReasons, $retained] = $this->retainCollisionChoices($expected,$existing,$retainCollisionSet);
                if ($unresolved > 0) {
                    if ($confirmation !== null) {
                        throw new PlayerIndexRejected('Existing collision choice is missing or ambiguous.');
                    }
                    return ['state'=>'reconcile-blocked','existing'=>count($existing),
                        'collision_keys'=>$collisionCount,'unresolved_collisions'=>$unresolved,'collision_reasons'=>$collisionReasons];
                }
            }
            // Fully validated collision groups are immutable, not candidates
            // for updates or insertions. Retain all original rows in the token.
            $remaining = array_values(array_filter($existing, fn ($row) => !isset($retained[$row['id']])));
            $plan = $this->plan($expected, $remaining, $inventory, $retainNative, $retainGraphicSources, $existing, $candidates);
            if (count($existing)+count($plan['inserts']) > 20000) {
                throw new PlayerIndexRejected('Reconciled index exceeds entry limit.');
            }
            if ($plan['blocked'] > 0) {
                if ($confirmation !== null) {
                    throw new PlayerIndexRejected('Index is ambiguous; no reconciliation permitted.');
                }
                return ['state'=>'reconcile-blocked', 'entries'=>count($expected)+count($retained),
                    'existing'=>count($existing), 'blocked'=>$plan['blocked'], 'collision_keys'=>$collisionCount,
                    'blocked_reasons'=>$plan['blocked_reasons']];
            }

            // Include the complete original bytes and exact ordered rows/IDs
            // in the token. No filenames or paths are returned to the caller.
            $token = hash('sha256', json_encode([
                'version'=>5, 'retain_graphic_sources'=>$retainGraphicSources, 'retain_native'=>$retainNative, 'retain_collision_choice'=>$retainCollisionChoice, 'retain_collision_set'=>$retainCollisionSet, 'file'=>$id, 'game'=>(int) $file->game_id,
                'maker'=>(int) $file->game->maker_id, 'archive'=>$digest,
                'existing'=>$existing, 'expected'=>$expected, 'candidates'=>$candidates, 'retained_ids'=>array_keys($retained),
            ], JSON_THROW_ON_ERROR));
            $result = ['state'=>'reconcile-ready', 'entries'=>count($expected)+count($retained),
                'existing'=>count($existing), 'update_values'=>count($plan['updates']),
                'insert_missing'=>count($plan['inserts']), 'retained_native'=>$plan['retained_native'], 'collision_keys'=>$collisionCount, 'retained_collision_rows'=>count($retained), 'retained_graphic_sources'=>$plan['retained_graphic_sources'], 'confirmation'=>$token];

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
        }, true, $retainNative || $retainGraphicSources, $retainCollisionChoice || $retainCollisionSet);
    }

    /**
     * No preference based on extension, ordering or content similarity.
     * Retain either a single exact historical choice or an entire bijective
     * set of exact historical rows, never selecting a new effective member.
     */
    private function retainCollisionChoices(array $candidates, array $existing, bool $retainSet): array
    {
        $groups = [];
        foreach ($candidates as $row) {
            $groups[$row['key']][] = $row;
        }
        $old = [];
        foreach ($existing as $row) {
            $old[$this->normalized($row['key'])][] = $row;
        }
        $selected = [];
        $retained = [];
        $count = $unresolved = 0;
        $reasons = ['missing_row'=>0,'multiple_rows'=>0,'key_variant'=>0,'member_or_value_mismatch'=>0,'incomplete_set'=>0,'duplicate_member'=>0];
        foreach ($groups as $key=>$group) {
            if (count($group) === 1) {
                $selected[] = $group[0];
                continue;
            }
            $count++;
            $choices = $old[$this->normalized($key)] ?? [];
            if ($retainSet) {
                // Require a bijection, not merely a plausible effective row.
                // All candidate members and all old IDs must survive intact.
                if (count($choices) !== count($group)) {
                    $unresolved++;
                    $reasons['incomplete_set']++;
                    continue;
                }
                $byMember = array_column($group,null,'filename');
                $ids = [];
                $seen = [];
                $reason = null;
                foreach ($choices as $choice) {
                    if ($choice['key'] !== $key) {
                        $reason = 'key_variant';
                        break;
                    }
                    $member = $choice['filename'];
                    if (!is_string($member) || !isset($byMember[$member])
                        || $this->normalized($choice['value']) !== $this->normalized($byMember[$member]['value'])) {
                        $reason = 'member_or_value_mismatch';
                        break;
                    }
                    if (isset($seen[$member])) {
                        $reason = 'duplicate_member';
                        break;
                    }
                    $seen[$member] = true;
                    $ids[$choice['id']] = true;
                }
                if ($reason !== null) {
                    $unresolved++;
                    $reasons[$reason]++;
                    continue;
                }
                $retained += $ids;
                continue;
            }
            if (count($choices) !== 1 || $choices[0]['key'] !== $key) {
                $unresolved++;
                $reason = count($choices) === 0 ? 'missing_row' : (count($choices) > 1 ? 'multiple_rows' : 'key_variant');
                $reasons[$reason]++;
                continue;
            }
            $choice = $choices[0];
            $matches = array_values(array_filter($group, fn ($row) =>
                $row['filename'] === $choice['filename']
                && $this->normalized($row['value']) === $this->normalized($choice['value'])));
            if (count($matches) !== 1) {
                $unresolved++;
                $reasons['member_or_value_mismatch']++;
                continue;
            }
            $selected[] = $matches[0];
        }
        return [$selected,$count,$unresolved,$reasons,$retained];
    }

    private function plan(array $expected, array $existing, array $inventory, bool $retainNative, bool $retainGraphicSources, array $allExisting, array $allCandidates): array
    {
        $byKey = [];
        foreach ($expected as $row) {
            $byKey[$row['key']] = $row;
        }
        $native = [];
        $prefix = null;
        if ($inventory) {
            // Derive the exact, case-sensitive root from the canonical LDB
            // member, never from an untrusted legacy key or path.
            foreach ($expected as $row) {
                if ($row['key'] === '.\\/rpg_rt.ldb') {
                    $prefix = substr($row['filename'],0,-strlen('rpg_rt.ldb'));
                    foreach ($inventory as $member=>$entry) {
                        if ($retainNative && !$entry['directory'] && $entry['size'] <= 64 * 1024 * 1024
                            && str_starts_with((string) $member,$prefix)
                            && in_array(strtolower(substr((string) $member,strlen($prefix))),['rpg_rt.exe','harmony.dll'],true)) {
                            $native[$member] = strtolower(substr((string) $member,strlen($prefix)));
                        }
                    }
                    break;
                }
            }
        }
        $normalizedExisting = [];
        $normalizedCandidates = [];
        $existingMembers = [];
        if ($retainGraphicSources) {
            foreach ($allExisting as $row) {
                $normalized = $this->normalized($row['key']);
                $normalizedExisting[$normalized] = ($normalizedExisting[$normalized] ?? 0)+1;
                if (is_string($row['filename'])) {
                    $existingMembers[$row['filename']] = ($existingMembers[$row['filename']] ?? 0)+1;
                }
            }
            foreach ($allCandidates as $row) {
                $normalizedCandidates[$this->normalized($row['key'])] = true;
            }
        }
        $seen = [];
        $seenNative = [];
        $updates = [];
        $retained = 0;
        $retainedGraphicSources = 0;
        $blocked = 0;
        $reasons = [];
        foreach ($existing as $row) {
            $key = $row['key'];
            if (isset($seen[$key])) {
                $blocked++;
                $reasons['duplicate_key'] = ($reasons['duplicate_key'] ?? 0)+1;
                continue;
            }
            $seen[$key] = true;
            if (!isset($byKey[$key])) {
                $member = $row['filename'];
                $basename = is_string($member) ? ($native[$member] ?? null) : null;
                if ($retainGraphicSources && $this->isLegacyGraphicSource($row,$inventory,$prefix)
                    && ($normalizedExisting[$this->normalized($key)] ?? 0) === 1
                    && !isset($normalizedCandidates[$this->normalized($key)])
                    && ($existingMembers[$member] ?? 0) === 1) {
                    $retainedGraphicSources++;
                    continue;
                }
                // The old harmony.dll array_search(0) bug omitted "./".
                $normalizedKey = $this->normalized($key);
                $allowedKeys = $basename === 'harmony.dll' ? ['harmony.dll','./harmony.dll'] : ['./rpg_rt.exe'];
                if ($basename === null || isset($seenNative[$basename])
                    || !in_array($normalizedKey,$allowedKeys,true)
                    || $this->normalized($row['value']) !== $normalizedKey) {
                    $blocked++;
                    $reason = $this->extraReason($row,$inventory,$prefix);
                    $reasons[$reason] = ($reasons[$reason] ?? 0)+1;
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
                $reasons['member_mismatch'] = ($reasons['member_mismatch'] ?? 0)+1;
                continue;
            }
            if ($row['value'] === $target['value']) {
                continue;
            }
            // EasyRPG index.json uses key=>ID, not value. Only a value with
            // equivalent spelling is eligible; MV uses value as a real path.
            if ($this->normalized($row['value']) !== $this->normalized($target['value'])) {
                $blocked++;
                $reasons['value_mismatch'] = ($reasons['value_mismatch'] ?? 0)+1;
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
        return ['blocked'=>$blocked, 'updates'=>$updates, 'inserts'=>$inserts, 'retained_native'=>$retained, 'retained_graphic_sources'=>$retainedGraphicSources, 'blocked_reasons'=>$reasons];
    }

    private function isLegacyGraphicSource(array $row, array $inventory, ?string $prefix): bool
    {
        $member = $row['filename'];
        if (!is_string($member) || $prefix === null || !str_starts_with($member,$prefix)
            || !isset($inventory[$member]) || $inventory[$member]['directory']
            || $inventory[$member]['size'] > 64 * 1024 * 1024) {
            return false;
        }
        $relative = substr($member,strlen($prefix));
        $parts = explode('/',$relative);
        if (count($parts) !== 2 || !in_array(strtolower($parts[0]),PlayerIndexBuilder::ASSET_FOLDERS,true)
            || !in_array(strtolower(pathinfo($relative,PATHINFO_EXTENSION)),self::GRAPHIC_SOURCE_EXTENSIONS,true)) {
            return false;
        }
        // Historical generator stripped the last extension. No guessed
        // alias, case-insensitive member lookup, or new playable content.
        $value = mb_strtolower(str_replace('/','\\/',$relative),'UTF-8');
        $key = preg_replace('/\\.\\w+$/D','',$value);
        return strlen($value) <= 1024 && $row['key'] === $key
            && $this->normalized($row['value']) === $this->normalized($value);
    }

    private function extraReason(array $row, array $inventory, ?string $prefix): string
    {
        $member = $row['filename'];
        if (!is_string($member) || $member === '') {
            return 'extra_missing_reference';
        }
        if (!$inventory) {
            return 'extra_unclassified';
        }
        if (!isset($inventory[$member])) {
            return 'extra_missing_member';
        }
        if ($inventory[$member]['directory']) {
            return 'extra_directory';
        }
        if ($inventory[$member]['size'] > 64 * 1024 * 1024) {
            return 'extra_oversized';
        }
        if ($prefix === null || !str_starts_with($member,$prefix)) {
            return 'extra_outside_root';
        }
        $relative = substr($member,strlen($prefix));
        $extension = strtolower(pathinfo($relative,PATHINFO_EXTENSION));
        // Fixed categories only; no filename, key, or arbitrary extension.
        return match ($extension) {
            'exe','dll','com','msi','bat','cmd','scr' => 'extra_native',
            'lsd' => 'extra_savegame',
            'txt','md','rtf' => 'extra_text',
            'ini','cfg','dat' => 'extra_metadata',
            'db','db3','sqlite','sqlite3' => 'extra_database',
            'bak','old','tmp','backup' => 'extra_backup',
            'ldb','lmt','lmu' => 'extra_engine_data',
            'psd','psp','pspimage','xcf','pdn','ase','aseprite' => 'extra_image_source',
            'zip','rar','7z','lzh','gz' => 'extra_archive',
            'ttf','otf','fon' => 'extra_font',
            'ds_store','url','lnk' => 'extra_desktop_metadata',
            '' => 'extra_no_extension',
            'png','bmp','xyz','jpg','jpeg','webp','gif','ico','tga' => 'extra_image',
            'wav','mid','midi','ogg','mp3','flac','wma','mod','xm','it','s3m','opus','aif','aiff' => 'extra_audio',
            default => 'extra_other',
        };
    }

    private function normalized(string $value): string
    {
        return mb_strtolower(str_replace('\\/', '/', $value), 'UTF-8');
    }
}
