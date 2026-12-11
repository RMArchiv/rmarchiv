<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Candidate-only filters using the exact public projection before pagination. */
final class ResourceMetadataFilters
{
    private const KEYS=['metadata_maker','metadata_license','metadata_creator','metadata_unknown_license'];

    public function parameters(array $query): array
    {
        $filters=[];
        foreach(self::KEYS as $key){
            $value=$query[$key]??'';
            if (!ResourceMetadataProjection::enabled()) {
                abort_unless($value==='',404);
            }
            abort_unless(is_string($value) && mb_check_encoding($value,'UTF-8')
                && mb_strlen($value)<=255 && preg_match('/\p{C}/u',$value)===0,422);
            $filters[$key]=trim($value);
        }
        $maker=$filters['metadata_maker'];
        abort_unless($maker==='' || (preg_match('/\A[1-9][0-9]{0,9}\z/',$maker)===1 && (int)$maker<=4294967295),422);
        abort_unless(in_array($filters['metadata_unknown_license'],['','1'],true),422);
        abort_if($filters['metadata_unknown_license']==='1' && $filters['metadata_license']!=='',422);
        return $filters;
    }

    public function makerOptions(): array
    {
        if (!ResourceMetadataProjection::enabled()) return [];
        $rows=DB::table('makers')->whereNull('deleted_at')->orderBy('title')->orderBy('id')->limit(251)->get(['id','title']);
        abort_if($rows->count()>250,503);
        return $rows->all();
    }

    /** Return the same snapshot used for matching so the filtered page cannot disagree. */
    public function apply(Builder $query,array $filters): ?array
    {
        if (!array_filter($filters,fn($value)=>$value!=='')) return null;
        abort_unless(ResourceMetadataProjection::enabled(),404);
        // Existing category, content-type and contributor constraints are already applied.
        // Do not truncate silently or filter only the current page.
        $ids=(clone $query)->reorder()->select('resources.id')->limit(1001)->get()
            ->map(fn($row)=>(int)$row->id)->all();
        $snapshot=app(ResourceMetadataProjection::class)->forFilterCandidates($ids);
        $matches=[];
        foreach($snapshot as $id=>$metadata){
            if ($filters['metadata_maker']!=='' && !in_array((int)$filters['metadata_maker'],array_column($metadata['makers'],'id'),true)) continue;
            if ($filters['metadata_unknown_license']==='1' && $metadata['license']!==null) continue;
            if ($filters['metadata_license']!=='' && $metadata['license']!==$filters['metadata_license']) continue;
            if ($filters['metadata_creator']!=='' && ($metadata['creator']===null
                || !str_contains($metadata['creator'],$filters['metadata_creator']))) continue;
            $matches[$id]=$metadata;
        }
        $query->whereIn('resources.id',array_keys($matches));
        return $matches;
    }
}
