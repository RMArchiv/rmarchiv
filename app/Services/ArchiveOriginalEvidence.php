<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\DB;

/** Private evidence linkage, not historical authenticity or public disclosure. */
final class ArchiveOriginalEvidence
{
    public function __construct(private ArchiveFixity $fixity, private ArchiveLifecycle $archive)
    {
    }

    public function currentMatch(GamesFile $file): ?object
    {
        $latest=DB::table('archive_file_checks')->where('gamefile_id',$file->id)->orderByDesc('id')->first();
        return $this->valid($file,$latest) ? $latest : null;
    }

    private function valid(GamesFile $file,?object $row): bool
    {
        return $row!==null && $row->status==='matched'
            && is_string($row->sha256) && preg_match('/\A[0-9a-f]{64}\z/',$row->sha256)===1
            && is_string($row->snapshot) && (int)$row->byte_size>0
            && $this->archive->available($file) && $this->fixity->snapshotMatches($file,$row->snapshot);
    }

    /** Latest successful comparison must refer to the same observed file, not just its ID. */
    public function matches(GamesFile $file,?object $bound,?object $latest): bool
    {
        return $bound!==null && $latest!==null && (int)$bound->gamefile_id===(int)$file->id
            && (int)$latest->gamefile_id===(int)$file->id
            && $bound->status==='matched' && $bound->sha256===$latest->sha256
            && (int)$bound->byte_size===(int)$latest->byte_size && $bound->snapshot===$latest->snapshot
            && $this->valid($file,$latest);
    }

    public function state(object $source,?GamesFile $file,?object $bound,?object $latest): string
    {
        if ($source->kind!=='original_file') return 'not_applicable';
        if (!$source->original_check_id) return 'unbound';
        return $file && $this->matches($file,$bound,$latest) ? 'bound' : 'stale';
    }

    /** Batched read for status and paginated source list; never expose observation fields. */
    public function states(iterable $sources,iterable $files): array
    {
        $sources=collect($sources)->filter(fn($s)=>$s->kind==='original_file');
        if ($sources->isEmpty()) return [];
        $files=collect($files)->keyBy('id');
        $boundIds=$sources->pluck('original_check_id')->filter()->unique();
        $bound=DB::table('archive_file_checks')->whereIn('id',$boundIds)->get()->keyBy('id');
        $latestIds=DB::table('archive_file_checks')->whereIn('gamefile_id',$sources->pluck('gamefile_id')->filter()->unique())
            ->groupBy('gamefile_id')->selectRaw('MAX(id)');
        $latest=DB::table('archive_file_checks')->whereIn('id',$latestIds)->get()->keyBy('gamefile_id');
        $states=[];
        foreach ($sources as $s) {
            $states[$s->id]=$this->state($s,$files->get($s->gamefile_id),$bound->get($s->original_check_id),$latest->get($s->gamefile_id));
        }
        return $states;
    }
}
