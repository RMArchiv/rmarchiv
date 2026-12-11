<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Public scalar projection; evidence and actor identities never selected. */
final class ResourceMetadataProjection
{
    private const MAX_IDS = 25;
    private const MAX_ROWS = 1000;

    public static function enabled(): bool
    {
        return config('resource_metadata.read_enabled') === true && HistoricalMediaBindings::isolatedTest();
    }

    public static function unknown(): array
    {
        return ['makers'=>[], 'creator'=>null, 'license'=>null, 'tool_version'=>null, 'tool_compatibility'=>null];
    }

    public function forIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_int($id) && $id > 0 && $id <= 4294967295)));
        if (count($ids)>self::MAX_IDS) {
            throw new \InvalidArgumentException('Resource metadata batch exceeds one listing page.');
        }
        return $this->project($ids,false);
    }

    /** A filter must use the same reducer, never a partial set of matches. */
    public function forFilterCandidates(array $ids): array
    {
        abort_unless(self::enabled(),404);
        abort_if(count($ids)>1000,503);
        return $this->project($ids,true);
    }

    private function project(array $ids,bool $strictBudget): array
    {
        $result = array_fill_keys($ids,self::unknown());

        // Deliberately stronger than a deployment flag until publication is authorized.
        // Disabled mode does not touch the new table (safe before migration).
        if (!$ids || !self::enabled()) {
            return $result;
        }

        try {
            $rows = DB::table('resource_metadata_claims as claims')
            ->join('resources','resources.id','=','claims.resource_id')
            ->leftJoin('makers',function($join){
                $join->on('makers.id','=','claims.maker_id')->whereNull('makers.deleted_at');
            })
            ->whereIn('claims.resource_id',$ids)
            ->where('claims.status','accepted')
            ->whereNotNull('claims.reviewed_at')
            ->where('claims.reviewed_at','<=',now())
            ->whereNotNull('claims.publication_verified_at')
            ->whereColumn('claims.publication_verified_at','=','claims.published_at')
            ->whereNotNull('claims.published_at')
            ->where('claims.published_at','<=',now())
            ->whereColumn('claims.published_at','>=','claims.reviewed_at')
            ->whereNull('claims.withdrawn_at')
            ->select(['claims.resource_id','claims.kind','claims.label','claims.maker_id',
                'makers.id as active_maker_id','makers.title as maker_title','resources.type as resource_type'])
            ->orderBy('claims.resource_id')->orderBy('claims.id')
            ->limit(self::MAX_ROWS+1)->get();
        } catch (\Illuminate\Database\QueryException $error) {
            // Older schemas cannot prove verified publication. Never silently
            // produce filter results from a partial or unavailable projection.
            if (!in_array($error->errorInfo[0]??null,['42S02','42S22'],true)) throw $error;
            abort_if($strictBudget,503);
            return $result;
        }
        // Never publish a partial set that could conceal a conflicting claim.
        if ($rows->count()>self::MAX_ROWS) {
            abort_if($strictBudget,503);
            return $result;
        }

        $labels = [];
        foreach ($rows as $row) {
            $id = (int)$row->resource_id;
            if ($row->kind==='maker') {
                if ($row->active_maker_id!==null && $row->label===null && self::valid($row->maker_title)) {
                    $result[$id]['makers'][(int)$row->active_maker_id] = [
                        'id'=>(int)$row->active_maker_id,'title'=>$row->maker_title,
                    ];
                }
            } elseif (in_array($row->kind,['creator','license'],true)
                || ($row->resource_type==='tools' && in_array($row->kind,['tool_version','tool_compatibility'],true))) {
                // A malformed accepted claim is a conflict too, not silently ignored.
                $labels[$id][$row->kind][] = $row->maker_id===null && self::valid($row->label) ? $row->label : null;
            }
        }
        foreach ($result as $id=>&$metadata) {
            ksort($metadata['makers'],SORT_NUMERIC);
            $metadata['makers']=array_values($metadata['makers']);
            foreach (['creator','license','tool_version','tool_compatibility'] as $kind) {
                $values=$labels[$id][$kind]??[];
                if ($values && $values[0]!==null && !array_filter($values,fn($value)=>$value!==$values[0])) {
                    $metadata[$kind]=$values[0];
                }
            }
        }
        unset($metadata);
        return $result;
    }

    private static function valid(mixed $label): bool
    {
        return is_string($label) && $label!=='' && trim($label)===$label
            && mb_check_encoding($label,'UTF-8') && mb_strlen($label)<=255
            && preg_match('/\p{C}/u',$label)===0;
    }
}
