<?php

namespace App\Services;

use App\Models\GamesFile;
use App\Models\PlayerIndexjson;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Classifies metadata references, not observed gameplay or blob identity. */
final class PlayerOversizedReferences
{
    public const COUNTERS = ['oversized_classified','exact_index_member','canonical_index_member',
        'mv_resource_candidate','mv_legacy_only_candidate','hash_mapping_candidate',
        'no_known_reference','unresolved_index_budget','invalid_member_path'];

    public function inspect(GamesFile $file, array $members): array
    {
        $counts = array_fill_keys(self::COUNTERS, 0);
        if ($members === []) {
            return $counts;
        }
        $rows = PlayerIndexjson::whereGamefileId($file->id)->orderBy('id')
            ->limit(PlayerIndexBudget::MAX_ROWS + 1)->get(['id','key','value','filename']);
        if ($rows->count() > PlayerIndexBudget::MAX_ROWS) {
            $counts['unresolved_index_budget'] = count($members);
            return $counts;
        }
        $byName = [];
        foreach ($rows as $row) {
            if (is_string($row->filename)) {
                $byName[$row->filename][] = $row->key;
            }
        }
        $maker = (int) $file->game()->value('maker_id');
        $prefix = $maker === 6 ? PlayerIndexjson::whereGamefileId($file->id)->first()?->value : null;
        $reader = app(PlayerArchive::class);
        foreach ($members as $member) {
            $counts['oversized_classified']++;
            try {
                $reader->validateMember($member);
            } catch (HttpExceptionInterface) {
                $counts['invalid_member_path']++;
                continue;
            }
            $keys = $byName[$member] ?? [];
            $exact = $keys !== [];
            $canonical = false;
            foreach ($keys as $key) {
                $canonical = $canonical || EasyRpgRuntimePath::forMember($key, $member) !== null;
            }
            $mv = $legacy = false;
            if (is_string($prefix) && str_starts_with($member, $prefix)) {
                $relative = substr($member, strlen($prefix));
                try {
                    $reader->validateMember($relative);
                    if ($relative !== 'js/plugins/OrangeMouseData.js') {
                        $mv = $relative === 'index.html' || in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)),
                            ['js','css','json','png','jpg','jpeg','gif','webp','ogg','m4a','mp3','wav','woff','woff2','ttf','otf','rpgmvp','rpgmvo','rpgmvm','bin'], true);
                        $legacy = !$mv;
                    }
                } catch (HttpExceptionInterface) {
                    // Not a valid resource-relative path.
                }
            }
            // Historical hash keys can be logical index keys or original names.
            // A match is metadata evidence only, not a byte-verified blob.
            $candidates = array_values(array_unique([$member, ...$keys]));
            $hash = DB::table('player_file_gamefile_rel')->where('gamefile_id', $file->id)
                ->whereIn('orig_filename', $candidates)->pluck('orig_filename')
                ->contains(fn ($key) => in_array($key, $candidates, true));
            $counts['exact_index_member'] += (int) $exact;
            $counts['canonical_index_member'] += (int) $canonical;
            $counts['mv_resource_candidate'] += (int) $mv;
            $counts['mv_legacy_only_candidate'] += (int) $legacy;
            $counts['hash_mapping_candidate'] += (int) $hash;
            $counts['no_known_reference'] += (int) (!$exact && !$mv && !$legacy && !$hash);
        }
        return $counts;
    }
}
