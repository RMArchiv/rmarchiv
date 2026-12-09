<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Game;
use App\Models\News;
use App\Models\UserList;
use App\Support\MediaVisibility;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Read-only candidate inventory with optional flat storage metadata reconciliation.
 * It is not an ACL, ownership proof, or instruction to delete/move files.
 */
final class HistoricalMediaInventory
{
    private const PREFIX = '/storage/attachments/';
    private const MAX_FIELD = 262144;
    private const MAX_NAMES = 100000;
    private const MAX_BYTES = 536870912;
    public const MAX_ROWS = 1000000;

    private function contexts(): array
    {
        return [
            'games'=>['games',['desc_md','desc_html'],Game::class],
            'news'=>['news',['news_md','news_html'],News::class],
            'lists'=>['user_lists',['desc_md','desc_html'],UserList::class],
            'comments'=>['comments',['comment_md','comment_html'],Comment::class],
            'messages'=>[(new Message())->getTable(),['body'],'restricted'],
            'reports'=>['user_reports',['reason','closed_remarks'],'restricted'],
            'events'=>['events',['description'],'restricted'],
            'forum'=>['board_posts',['content_md','content_html'],'forum'],
            'faq'=>['faq',['desc_md','desc_html'],'public'],
            'resources'=>['resources',['desc_md','desc_html','content_path'],'public'],
            'revisions'=>['revisions',['old_value','new_value'],'historical'],
        ];
    }

    /** Normalize common legacy URL encodings once. Never use candidates as paths. */
    public static function candidates(string $text): array
    {
        $text = rawurldecode(html_entity_decode($text, ENT_QUOTES|ENT_HTML5, 'UTF-8'));
        $prefix = preg_quote(self::PREFIX,'~');
        $pattern = '~'.$prefix.'([a-zA-Z0-9][a-zA-Z0-9._-]{0,250}\.(?:png|jpe?g|gif|webp))(?=$|[\s"\'<>)\]?#])~i';
        $count = preg_match_all('~'.$prefix.'~i',$text);
        $matches = preg_match_all($pattern,$text,$found);
        if ($count===false || $matches===false) throw new \RuntimeException('Reference parser failed.');
        return ['names'=>array_values(array_unique($found[1])), 'unparsed'=>$count-$matches];
    }

    private function classification(string $context, int $id): string
    {
        if (in_array($context,['restricted','public','historical'],true)) return $context;
        if ($context==='forum') {
            // Orphaned posts are not proof of a currently public reference.
            return DB::table('board_posts')->where('board_posts.id',$id)
                ->join('board_threads','board_threads.id','=','board_posts.thread_id')
                ->join('board_cats','board_cats.id','=','board_threads.cat_id')
                ->exists() ? 'public' : 'historical';
        }
        $model=$context::find($id);
        return $model && MediaVisibility::content($model,null,false) ? 'public' : 'restricted';
    }

    public function report(int $limit = self::MAX_ROWS, bool $checkFiles = false): array
    {
        return $this->scan($limit,$checkFiles,false)['report'];
    }

    /** Internal review only. Never serialize the returned candidate keys or row identities. */
    public function bindingReview(int $limit = self::MAX_ROWS): array
    {
        $scan=$this->scan($limit,true,true);
        return app(HistoricalMediaReview::class)->review($scan['report'],$scan['candidates'],$scan['deadline']);
    }

    /** Separate read-only decision evidence for mixed references. */
    public function mixedReview(int $limit = self::MAX_ROWS): array
    {
        $scan=$this->scan($limit,true,true);
        $report=$scan['report'];
        $summary=['complete'=>false,'mixed'=>$report['classes']['mixed'],'assessed'=>0,
            'confirmed_public_and_restricted'=>0,'unclear'=>0,'context_pairs'=>[],
            'revision_overlap'=>0,'regular_files'=>0,'decision_required'=>true];
        if (!$report['scan_complete'] || !($report['files']['complete']??false)
            || array_sum(array_column($report['contexts'],'unparsed'))!==0) return $summary;
        $summary['regular_files']=$report['files']['by_class']['mixed']['regular'];
        foreach ($scan['candidates'] as $name=>$candidate) {
            if (!isset($candidate['public'],$candidate['restricted'])) continue;
            if (hrtime(true)>$scan['deadline']) return $summary;
            $summary['assessed']++;
            if (isset($candidate['historical'])) $summary['revision_overlap']++;
            if ($candidate['public']!==1 || $candidate['restricted']!==1
                || ($candidate['non_revision_rows']??0)!==2) {
                $summary['unclear']++;
                continue;
            }
            $public=$candidate['source_by_class']['public']??null;
            $restricted=$candidate['source_by_class']['restricted']??null;
            if (!$public || !$restricted
                || !$this->confirmMixedSource($name,$public,'public')
                || !$this->confirmMixedSource($name,$restricted,'restricted')
                || !HistoricalMediaReview::regularFile($name)) {
                $summary['unclear']++;
                continue;
            }
            $pair=$public[0].' / '.$restricted[0];
            $summary['context_pairs'][$pair]=($summary['context_pairs'][$pair]??0)+1;
            $summary['confirmed_public_and_restricted']++;
        }
        $summary['complete']=hrtime(true)<=$scan['deadline'] && $summary['assessed']===$summary['mixed'];
        return $summary;
    }

    /** Internal, single-case plan for the specifically approved forum/message split. */
    public function mixedMessagePlan(): array
    {
        $scan=$this->scan(self::MAX_ROWS,true,true);
        $report=$scan['report'];
        if (!$report['scan_complete'] || !($report['files']['complete']??false)
            || array_sum(array_column($report['contexts'],'unparsed'))!==0
            || $report['classes']['mixed']!==1) {
            throw new \RuntimeException('Mixed media review refused.');
        }
        foreach ($scan['candidates'] as $name=>$candidate) {
            if (!isset($candidate['public'],$candidate['restricted'])) continue;
            $public=$candidate['source_by_class']['public']??null;
            $restricted=$candidate['source_by_class']['restricted']??null;
            if ($candidate['public']!==1 || $candidate['restricted']!==1
                || ($candidate['non_revision_rows']??0)!==2
                || ($public[0]??null)!=='forum' || ($restricted[0]??null)!=='messages'
                || !$this->confirmMixedSource($name,$public,'public')
                || !$this->confirmMixedSource($name,$restricted,'restricted')
                || !HistoricalMediaReview::regularFile($name) || hrtime(true)>$scan['deadline']) {
                throw new \RuntimeException('Mixed media review refused.');
            }
            return ['name'=>$name,'message_id'=>$restricted[1]];
        }
        throw new \RuntimeException('Mixed media review refused.');
    }

    private function confirmMixedSource(string $name,array $source,string $expected): bool
    {
        [$label,$id]=$source;
        [$table,$fields,$classification]=$this->contexts()[$label];
        $query=DB::table($table)->where('id',$id)->select('id');
        foreach ($fields as $field) {
            $query->selectRaw('LEFT(CAST('.$field.' AS BINARY), '.(self::MAX_FIELD+1).') AS '.$field);
        }
        $row=$query->first();
        if (!$row || $this->classification($classification,$id)!==$expected) return false;
        $values=array_map(fn($field)=>(string)$row->{$field},$fields);
        foreach ($values as $value) if (strlen($value)>self::MAX_FIELD) return false;
        if (!HistoricalMediaReview::localReference($name,$values)) return false;
        if ($label==='messages') {
            $message=Message::find($id);
            $thread=$message?->thread;
            return $message!==null && $message->deleted_at===null
                && $thread!==null && $thread->deleted_at===null && $thread->participants()->exists()
                && DB::table('users')->where('id',$message->user_id)->exists();
        }
        if (in_array($label,['games','news','lists','comments'],true)) {
            $model=$classification::find($id);
            return $model!==null && $model->deleted_at===null
                && ($expected==='public' || $label==='news' || $label==='games' || $label==='lists');
        }
        // Only the existing established public contract is confirmed for these.
        return $expected==='public' && in_array($label,['forum','faq','resources'],true);
    }

    private function scan(int $limit, bool $checkFiles, bool $review): array
    {
        if ($limit<1 || $limit>self::MAX_ROWS) throw new \InvalidArgumentException('Invalid scan limit.');
        $contexts=[]; $names=[]; $rows=0; $bytes=0; $complete=true;
        // Bound memory, transferred text and runtime. A partial scan is never
        // interpreted as proof that an attachment has no other references.
        $deadline=hrtime(true)+45_000_000_000;
        $contextBit=0; $contextLabels=[];
        foreach ($this->contexts() as $label=>[$table,$fields,$classification]) {
            $bit=1 << $contextBit++;
            if ($label!=='revisions') $contextLabels[$bit]=$label;
            $stats=['rows'=>0,'matched_rows'=>0,'public_refs'=>0,'restricted_refs'=>0,'historical_refs'=>0,'unparsed'=>0];
            $contexts[$label]=$stats;
            if (!$complete) continue;
            $query=DB::table($table)->select('id');
            if ($label==='revisions') {
                if ($review) $query->addSelect('revisionable_type','revisionable_id');
                // Never read arbitrary revision values (e.g. account fields).
                $query->whereIn('revisionable_type', [
                    Game::class,News::class,UserList::class,Comment::class,
                    \App\Models\BoardPost::class,\App\Models\Resource::class,
                    \App\Models\Event::class,\App\Models\UserReport::class,
                    'App\Models\Faq','App\Models\FAQ',Message::class,
                ])->whereIn('key', ['desc_md','desc_html','news_md','news_html','comment_md','comment_html',
                    'body','reason','closed_remarks','description','content_md','content_html','content_path']);
            }
            foreach ($fields as $field) {
                // All identifiers are compile-time allowlisted above, not input.
                $query->selectRaw('LEFT(CAST('.$field.' AS BINARY), '.(self::MAX_FIELD+1).') AS '.$field);
            }
            $upper=(int)DB::table($table)->max('id');
            foreach ($query->where('id','<=',$upper)->lazyById(100) as $row) {
                if ($rows >= $limit || hrtime(true)>$deadline) {$complete=false; break;}
                $rowNames=[]; $unparsed=0;
                foreach ($fields as $field) {
                    $value=(string)$row->{$field};
                    $bytes+=strlen($value);
                    if (strlen($value)>self::MAX_FIELD || $bytes>self::MAX_BYTES) {
                        $complete=false;
                        break 2;
                    }
                    $candidate=self::candidates($value);
                    $unparsed+=$candidate['unparsed'];
                    foreach ($candidate['names'] as $name) $rowNames[$name]=true;
                }
                $rows++; $stats['rows']++;
                $stats['unparsed']+=$unparsed;
                if ($rowNames===[] && $unparsed===0) continue;
                $stats['matched_rows']++;
                if ($rowNames===[]) continue;
                $class=$this->classification($classification,(int)$row->id);
                foreach ($rowNames as $name=>$_) {
                    if (!isset($names[$name]) && count($names)>=self::MAX_NAMES) {
                        $complete=false;
                        break 2;
                    }
                    $names[$name][$class]=($names[$name][$class]??0)+1;
                    if ($label!=='revisions') {
                        $names[$name]['non_revision_contexts']=($names[$name]['non_revision_contexts']??0)|$bit;
                        $names[$name]['non_revision_rows']=($names[$name]['non_revision_rows']??0)+1;
                        if ($review) {
                            if ($names[$name]['non_revision_rows']===1) {
                                $names[$name]['source']=[$label,(int)$row->id];
                            }
                            $names[$name]['source_by_class'][$class]??=[$label,(int)$row->id];
                        }
                    } elseif ($review) {
                        $parent=[(string)$row->revisionable_type,(int)$row->revisionable_id];
                        if (isset($names[$name]['revision_parent']) && $names[$name]['revision_parent']!==$parent) {
                            $names[$name]['revision_conflict']=true;
                        }
                        $names[$name]['revision_parent']=$parent;
                    }
                    $stats[$class.'_refs']++;
                }
            }
            $contexts[$label]=$stats;
        }
        $classes=['public_only'=>0,'restricted_only'=>0,'mixed'=>0,'historical_only'=>0];
        $historicalOverlap=0;
        $referenceCounts=['no_non_revision_row'=>0,'single_non_revision_row'=>0,'multiple_non_revision_rows'=>0,
            'single_non_revision_context'=>0,'multiple_non_revision_contexts'=>0,'multiple_any_rows'=>0];
        $byClass=array_fill_keys(array_keys($classes),$referenceCounts);
        $fileClasses=[];
        $singleContextByClass=array_fill_keys(array_keys($classes),array_fill_keys(array_values($contextLabels),0));
        foreach ($names as $name=>$classesForName) {
            $public=isset($classesForName['public']);
            $restricted=isset($classesForName['restricted']);
            if (isset($classesForName['historical']) && ($public||$restricted)) $historicalOverlap++;
            $class=$public && $restricted ? 'mixed' : ($public ? 'public_only' : ($restricted ? 'restricted_only' : 'historical_only'));
            $classes[$class]++;
            $rowCount=$classesForName['non_revision_rows']??0;
            $mask=$classesForName['non_revision_contexts']??0;
            $keys=[$rowCount===0 ? 'no_non_revision_row' : ($rowCount===1 ? 'single_non_revision_row' : 'multiple_non_revision_rows')];
            $singleContext=$mask!==0 && ($mask & ($mask-1))===0;
            if ($mask!==0) $keys[]=$singleContext ? 'single_non_revision_context' : 'multiple_non_revision_contexts';
            if ($singleContext) $singleContextByClass[$class][$contextLabels[$mask]]++;
            if (($classesForName['public']??0)+($classesForName['restricted']??0)+($classesForName['historical']??0)>1) {
                $keys[]='multiple_any_rows';
            }
            foreach ($keys as $key) {
                $referenceCounts[$key]++;
                $byClass[$class][$key]++;
            }
            if ($checkFiles && $complete) {
                $shape=$rowCount===0 ? 'revision_only' : ($rowCount===1 ? 'single_row'
                    : ($singleContext ? 'multiple_rows_single_context' : 'multiple_contexts'));
                $fileClasses[$name]=['class'=>$class,'shape'=>$shape];
            }
        }
        $report=['scan_complete'=>$complete,'rows'=>$rows,'unique_candidates'=>count($names),
            'classes'=>$classes,'historical_overlap'=>$historicalOverlap,'contexts'=>$contexts,
            'reference_counts'=>$referenceCounts,'reference_counts_by_class'=>$byClass,
            'single_context_by_class'=>$singleContextByClass];
        if ($checkFiles) {
            $report['files']=$complete
                ? app(HistoricalMediaFiles::class)->reconcile($fileClasses,$deadline)
                : ['complete'=>false,'reason'=>'reference-scan-incomplete'];
        }
        return ['report'=>$report,'candidates'=>$review?$names:[],'deadline'=>$deadline];
    }
}
