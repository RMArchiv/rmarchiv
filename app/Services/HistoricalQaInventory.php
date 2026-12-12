<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DomainException;

final class HistoricalQaInventory
{
    public const GAMES = [3794=>'RMArchiv-QA-TEST-570 GAME',3795=>'RMArchiv-QA-TEST-581 VOTE ONLY'];
    public const DEVELOPERS = [2579=>'RMArchiv-QA-TEST-570 TEAM',2580=>'RMArchiv-QA-TEST-573 TEAM'];
    public const FILES = [5116,5117,5118,5119,5120];
    public const COMMENTS = [966,967,968];
    public const LIST = 15;
    public const SHOUT = 3381;
    public const REHEARSAL_REASON = 'Historical QA fixture rehearsal #617';

    private array $rows = [];

    private function exact(string $name, Builder $query, array $expected, bool $lock, string $key = 'id'): array
    {
        $rows = $query->orderBy($key)->limit(count($expected)+1)->when($lock, fn ($q) => $q->lockForUpdate())->get()->all();
        $ids = array_map(fn ($row) => $key === 'id' ? (int)$row->{$key} : (string)$row->{$key}, $rows);
        sort($expected);
        if ($ids !== $expected) {
            throw new DomainException('Historical inventory drift: '.$name.'. Reconcile the inventory before any transfer.');
        }
        // Full rows bind the approved preview to the actual data, but are never printed.
        $this->rows[$name] = $rows;
        return $rows;
    }

    private function check(bool $valid, string $name): void
    {
        if (!$valid) throw new DomainException('Historical identity mismatch: '.$name.'.');
    }

    public function inspect(int $owner, bool $lock): array
    {
        $this->rows = [];
        $games = array_keys(self::GAMES);
        $developers = array_keys(self::DEVELOPERS);
        $actor = User::query()->find($owner);
        $this->check($actor && !$actor->isBanned() && $actor->hasRole('owner'), 'QA owner');
        $parentQuery = DB::table('games')->whereIn('id',$games)->select('games.*');
        if (Schema::hasColumn('games','lost_register_public')) {
            $parentQuery->addSelect('games.lost_register_public');
        }
        $parents = $this->exact('games', $parentQuery, $games,$lock);
        $teams = $this->exact('developers', DB::table('developer')->whereIn('id',$developers),$developers,$lock);
        // The unreleased register schema is optional on the current DEV
        // deployment. When present, reject any dependent register history.
        foreach (['lost_game_search_events','lost_game_visibility_guards','lost_game_file_guards'] as $table) {
            if (Schema::hasTable($table)) {
                $this->exact($table, DB::table($table)->whereIn('game_id',$games), [], $lock,
                    $table === 'lost_game_search_events' ? 'id' : 'game_id');
            }
        }
        foreach ($parents as $row) {
            if (property_exists($row,'lost_register_public')) {
                $expected = $row->deleted_at === null && (string)$row->is_banned === '0'
                    && (string)$row->internal_qa === '0' && (string)$row->nsfw === '0';
                $this->check((string)$row->lost_register_public === ($expected ? '1' : '0'),
                    'derived register visibility '.$row->id);
            }
        }
        foreach ([$parents,$teams] as $i=>$rows) {
            foreach ($rows as $row) {
                $label = ($i===0?self::GAMES:self::DEVELOPERS)[$row->id];
                $this->check((int)$row->user_id===$owner && $row->deleted_at===null
                    && in_array($i===0?$row->title:$row->name,[$label,$label.' (synthetic)'],true), 'parent '.$row->id);
            }
        }
        foreach ($this->exact('developer relations',DB::table('games_developer')->whereIn('developer_id',$developers),[4606,4607],$lock) as $row) {
            $this->check((int)$row->game_id===3794 && (int)$row->user_id===$owner && $row->deleted_at===null,'developer relation');
        }
        // Also refuse unrelated developer relationships on the historical games.
        $this->exact('game developer relations',DB::table('games_developer')->whereIn('game_id',$games),[4606,4607],$lock);
        foreach ($this->exact('files',DB::table('games_files')->whereIn('game_id',$games),self::FILES,$lock) as $row) {
            $this->check((int)$row->game_id===3794 && (int)$row->user_id===$owner,'file '.$row->id);
        }
        foreach ($this->exact('screenshots',DB::table('screenshots')->whereIn('game_id',$games),[18673,18674],$lock) as $row) {
            $this->check((int)$row->game_id===3794 && (int)$row->user_id===$owner,'screenshot '.$row->id);
        }
        $comments=$this->exact('comments',DB::table('comments')->where('content_type','game')->whereIn('content_id',$games),self::COMMENTS,$lock);
        foreach ($comments as $row) {
            $this->check((int)$row->user_id===$owner && (int)$row->content_id===($row->id==968?3795:3794),'comment '.$row->id);
        }
        $this->exact('game aliases',DB::table('game_aliases')->whereIn('game_id',$games),[1],$lock);
        $this->exact('developer aliases',DB::table('developer_aliases')->whereIn('developer_id',$developers),[1],$lock);
        $this->exact('alias audit',DB::table('alias_audit')->where(fn ($q)=>$q
            ->where(fn ($q)=>$q->where('kind','game')->whereIn('parent_id',$games))
            ->orWhere(fn ($q)=>$q->where('kind','developer')->whereIn('parent_id',$developers))),range(1,10),$lock);
        $state=$this->exact('library state',DB::table('user_game_states')->whereIn('game_id',$games),[1],$lock)[0];
        $this->check((int)$state->user_id===$owner && (int)$state->game_id===3795,'library state');
        $list=$this->exact('collection',DB::table('user_lists')->where('id',self::LIST),[self::LIST],$lock)[0];
        $this->check((int)$list->user_id===$owner && !(bool)$list->is_public
            && in_array($list->title,['RMArchiv-QA-TEST-589 COLLECTION','RMArchiv-QA-TEST-589 COLLECTION (synthetic)'],true),'collection');
        $items=$this->exact('collection items',DB::table('user_list_items')->where(fn ($q)=>$q->where('list_id',self::LIST)
            ->orWhere(fn ($q)=>$q->where('content_type','game')->whereIn('content_id',$games))),[1438,1439],$lock);
        foreach ($items as $row) {
            $this->check((int)$row->list_id===self::LIST && (int)$row->user_id===$owner && $row->content_type==='game'
                && in_array((int)$row->content_id,$games,true),'collection item');
        }
        $membership=array_map(fn ($row)=>(int)$row->content_id,$items);
        sort($membership);
        $this->check($membership===$games,'collection membership');
        $shout=$this->exact('shout',DB::table('shoutbox')->where('id',self::SHOUT),[self::SHOUT],$lock)[0];
        $this->check((int)$shout->user_id===$owner && \App\Models\Shoutbox::hasQaMarker($shout->shout_md),'shout marker');
        $types=[Game::class,'App\\Game'];
        $this->exact('activity',DB::table('activity_log')->whereIn('subject_type',$types)->whereIn('subject_id',$games),[7727,7728],$lock);
        $this->exact('revisions',DB::table('revisions')->whereIn('revisionable_type',$types)->whereIn('revisionable_id',$games),range(22599,22603),$lock);
        $this->exact('download log',DB::table('user_download_log')->whereIn('gamefile_id',self::FILES),array_merge(range(274756,274760),range(353145,353148)),$lock);
        $this->exact('attachments',DB::table('content_attachments')->where(fn ($q)=>$q->whereIn('game_id',$games)
            ->orWhereIn('comment_id',self::COMMENTS)->orWhere('list_id',self::LIST)),[],$lock,'filename');
        foreach (['archive_file_checks','games_savegames','player_indexjson','player_file_gamefile_rel','player_feedback','easyticket'] as $table) {
            $this->exact($table,DB::table($table)->whereIn('gamefile_id',self::FILES),[],$lock);
        }
        foreach (['user_manual_playtimes','user_credits','games_coupdecoeur'] as $table) {
            $this->exact($table,DB::table($table)->whereIn('game_id',$games),[],$lock);
        }
        foreach (['archive_sources','play_sessions'] as $table) {
            $this->exact($table,DB::table($table)->where(fn ($q)=>$q->whereIn('game_id',$games)
                ->orWhereIn('gamefile_id',self::FILES)),[],$lock);
        }
        $this->exact('awards',DB::table('games_awards')->where(fn ($q)=>$q->whereIn('game_id',$games)
            ->orWhereIn('developer_id',$developers)),[],$lock);
        $this->exact('developer claims',DB::table('users_developers')->whereIn('developer_id',$developers),[],$lock);
        $this->exact('tags',DB::table('tag_relations')->where('content_type','game')->whereIn('content_id',$games),[],$lock);
        $this->exact('reports',DB::table('user_reports')->where(fn ($q)=>$q
            ->where(fn ($q)=>$q->where('content_type','game')->whereIn('content_id',$games))
            ->orWhere(fn ($q)=>$q->where('content_type','comment')->whereIn('content_id',self::COMMENTS))),[],$lock);
        $this->exact('duplicate reviews',DB::table('archive_duplicate_reviews')->where(fn ($q)=>$q->whereIn('left_file_id',self::FILES)
            ->orWhereIn('right_file_id',self::FILES)),[],$lock);
        $changes=['games'=>count(array_filter($parents,fn ($row)=>!$row->internal_qa)),
            'developers'=>count(array_filter($teams,fn ($row)=>!$row->internal_qa))];
        // A historical transfer is an all-or-none audited transition. A manual
        // or partial mark is not evidence that the whole inventory was reviewed.
        $this->check(in_array($changes,[['games'=>2,'developers'=>2],['games'=>0,'developers'=>0]],true),
            'mixed classification');
        $auditState=[];
        foreach (['internal_qa_audit'=>['game_id',$games],'internal_qa_developer_audit'=>['developer_id',$developers]] as $table=>[$key,$ids]) {
            $rows=DB::table($table)->whereIn($key,$ids)->orderBy($key)->orderBy('id')->limit(3)
                ->when($lock,fn ($q)=>$q->lockForUpdate())->get()->all();
            $expected=$changes['games']===2?[]:$ids;
            $this->check(array_map(fn ($row)=>(int)$row->{$key},$rows)===$expected,'classification audit '.$table);
            foreach ($rows as $row) {
                $this->check((int)$row->old_value===0 && (int)$row->new_value===1
                    && $row->reason===self::REHEARSAL_REASON,'classification audit transition');
            }
            $auditState[$table]=$rows;
        }
        $digest=hash('sha256',serialize([$owner,$this->rows,$auditState]));
        $preserved=$this->rows;
        foreach (['games','developers'] as $name) {
            $preserved[$name]=array_map(function ($row) use ($name) {
                $values=(array)$row;
                unset($values['internal_qa'],$values['updated_at']);
                // Only the verified derived value changes with classification.
                // Full preview digest still binds it and every original field.
                if ($name === 'games') unset($values['lost_register_public']);
                return $values;
            },$preserved[$name]);
        }
        return ['digest'=>$digest,'preserved_digest'=>hash('sha256',serialize([$owner,$preserved])),
            'changes'=>$changes,'counts'=>array_map('count',$this->rows)];
    }
}
