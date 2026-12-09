<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\News;
use App\Support\MediaVisibility;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Conservative per-candidate confirmation. No content or path leaves the command. */
final class HistoricalMediaReview
{
    /** Exact local references, not an external URL containing the same path. */
    public static function localReference(string $name, array $fields): bool
    {
        $found=false;
        $suffix='(?=$|[\s"\'<>)\]?#])';
        $path='/storage/attachments/'.preg_quote($name,'~');
        foreach ($fields as $field) {
            $text=rawurldecode(html_entity_decode((string)$field, ENT_QUOTES|ENT_HTML5,'UTF-8'));
            $all=preg_match_all('~'.$path.$suffix.'~',$text);
            // The leading boundary excludes a foreign host, nested path,
            // query parameter and protocol-relative external authority.
            $local=preg_match_all('~(?:^|[\s"\'<(])(?:(?:https?://|//)(?:www\.rmarchiv\.de|rmarchiv\.de|dev\.rmarchiv\.de))?'.$path.$suffix.'~i',$text);
            if ($all===false || $local===false || $all!==$local) return false;
            if ($all>0) $found=true;
        }
        return $found;
    }

    public static function identity(object $row, string $kind): string
    {
        return hash('sha256',json_encode([$kind,(int)$row->id,(int)$row->user_id,
            (string)$row->created_at,$kind==='message'?(int)$row->thread_id:null],JSON_THROW_ON_ERROR));
    }

    public function review(array $report,array $candidates,int $deadline): array
    {
        $summary=['complete'=>false,'restricted'=>0,'confirmed'=>0,'messages'=>0,'news'=>0,
            'mixed'=>$report['classes']['mixed'],'unclear'=>0,'reasons'=>[]];
        if (!$report['scan_complete'] || !($report['files']['complete']??false)
            || array_sum(array_column($report['contexts'],'unparsed'))!==0) {
            return ['summary'=>$summary,'bindings'=>[]];
        }
        $bindings=[];
        foreach ($candidates as $name=>$candidate) {
            if (!isset($candidate['restricted']) || isset($candidate['public'])) continue;
            $summary['restricted']++;
            if (hrtime(true)>$deadline) return ['summary'=>$summary,'bindings'=>[]];
            $reason=null;
            $binding=$this->confirm($name,$candidate,$reason);
            if ($binding===null) {
                $summary['unclear']++;
                $summary['reasons'][$reason]=($summary['reasons'][$reason]??0)+1;
                continue;
            }
            $bindings[hash('sha256',$name)]=$binding;
            $summary['confirmed']++;
            $summary[$binding['kind']==='message'?'messages':'news']++;
        }
        if (hrtime(true)>$deadline) return ['summary'=>$summary,'bindings'=>[]];
        ksort($bindings,SORT_STRING);
        $summary['complete']=true;
        return ['summary'=>$summary,'bindings'=>$bindings];
    }

    private function confirm(string $name,array $candidate,?string &$reason): ?array
    {
        if (($candidate['non_revision_rows']??0)!==1 || !isset($candidate['source'])) {
            $reason='multiple-or-missing-context';
            return null;
        }
        [$label,$id]=$candidate['source'];
        if (!in_array($label,['messages','news'],true)) {
            $reason='unsupported-context';
            return null;
        }
        $kind=$label==='messages'?'message':'news';
        $class=$kind==='message'?Message::class:News::class;
        if (isset($candidate['revision_conflict']) || (isset($candidate['revision_parent'])
            && $candidate['revision_parent']!==[$class,$id])) {
            $reason='conflicting-revision-context';
            return null;
        }
        $row=$class::find($id);
        if (!$row || $row->deleted_at!==null || !$row->created_at
            || !DB::table('users')->where('id',$row->user_id)->exists()) {
            $reason='inactive-context';
            return null;
        }
        if ($kind==='message') {
            $thread=$row->thread;
            if (!$thread || $thread->deleted_at!==null || !$thread->participants()->exists()) {
                $reason='inactive-context';
                return null;
            }
            $fields=[$row->body];
        } else {
            if (MediaVisibility::content($row,null,false)) {
                $reason='visibility-changed';
                return null;
            }
            $fields=[$row->news_md,$row->news_html];
        }
        if (!self::localReference($name,$fields)) {
            $reason='ambiguous-reference';
            return null;
        }
        if (!self::regularFile($name)) {
            $reason='unsafe-or-missing-file';
            return null;
        }
        return ['kind'=>$kind,'context_id'=>$id,'identity'=>self::identity($row,$kind)];
    }

    /** Never open bytes. Only a canonical, readable regular single-link entry. */
    public static function regularFile(string $name): bool
    {
        if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,250}\.(?:png|jpe?g|gif|webp)\z/i',$name)) return false;
        $root=rtrim(Storage::disk('local')->path('attachments'),DIRECTORY_SEPARATOR);
        $path=$root.DIRECTORY_SEPARATOR.$name;
        clearstatcache(true,$path);
        $stat=@lstat($path);
        return is_array($stat) && ($stat['mode']&0170000)===0100000
            && $stat['nlink']===1 && realpath($root)===$root
            && realpath($path)===$path && is_readable($path);
    }
}
