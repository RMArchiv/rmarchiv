<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesFile;
use App\Models\User;
use App\Support\GameVisibility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One public disclosure rule for web and API. Never serialize a receipt itself. */
final class PublicArchiveChecksum
{
    public const HIDDEN = ['sha256' => null, 'checksum_checked_at' => null];

    public function __construct(private ArchiveFixity $fixity, private ArchiveLifecycle $archive)
    {
    }

    /** @return array<int,array{sha256:string,checksum_checked_at:string}> */
    public function forFiles(iterable $files, ?User $viewer = null): array
    {
        if (config('preservation.public_checksums_enabled') !== true || $viewer?->isBanned()) return [];
        $ids = collect($files)->pluck('id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
        if ($ids->isEmpty()) return [];

        $result = [];
        foreach ($ids->chunk(200) as $chunk) {
            // Read fresh policy and latest observation together, without cached
            // Eloquent relations. Select MAX before filtering the receipt status.
            $latest = DB::table('archive_file_checks')->whereIn('gamefile_id', $chunk)
                ->groupBy('gamefile_id')->selectRaw('MAX(id) AS receipt_id');
            $rows = GameVisibility::apply(DB::table('games_files')
                ->join('games', 'games.id', '=', 'games_files.game_id'))
                ->whereIn('games_files.id', $chunk)
                ->whereNull('games_files.deleted_at')->where('games_files.forbidden', 0)
                // Known reserved synthetic fixtures must not be published even
                // before their historical classification is completed (#617).
                ->where('games.title', 'not like', 'RMArchiv-QA-TEST%')
                ->where(fn ($q) => $q->whereNull('games_files.release_version')
                    ->orWhere('games_files.release_version', 'not like', 'RMArchiv-QA-TEST%'))
                ->join('archive_file_checks as receipt', 'receipt.gamefile_id', '=', 'games_files.id')
                ->whereIn('receipt.id', $latest)->where('receipt.status', 'matched')
                ->select('games_files.*', 'receipt.sha256 as public_sha256',
                    'receipt.snapshot as public_snapshot', 'receipt.checked_at as public_checked_at')
                ->useWritePdo()->get();

            foreach ($rows as $row) {
                if (!is_string($row->public_sha256) || !preg_match('/\A[0-9a-f]{64}\z/', $row->public_sha256)
                    || !is_string($row->public_snapshot) || !$row->public_checked_at) continue;
                $file = (new GamesFile())->newFromBuilder((array) $row);
                if (!$this->archive->available($file) || !$this->fixity->snapshotMatches($file, $row->public_snapshot)) continue;
                $result[(int) $file->id] = [
                    'sha256' => $row->public_sha256,
                    'checksum_checked_at' => Carbon::parse($row->public_checked_at, config('app.timezone'))->toIso8601String(),
                ];
            }
        }
        return $result;
    }
}
