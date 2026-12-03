<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Helpers;

use Carbon\Carbon;
use App\Models\Game;
use App\Models\Developer;
use App\Models\GamesFile;
use App\Models\UserOnline;
use App\Models\BoardThread;
use App\Models\BoardThreadsTracker;
use App\Models\GamesDeveloper;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Class DatabaseHelper
 * @package App\Helpers
 */
class DatabaseHelper
{
    /** Sets Vots and Comments
     * @param $gameid
     */
    public static function setVotesAndComments($gameid)
    {
        $game = Game::whereId($gameid)->first();

        $votes = $game->votes;
        Game::whereId($gameid)
            ->update([
                'voteup'   => $votes['up'],
                'votedown' => $votes['down'],
                'avg'      => $votes['avg'],
                'comments' => $game->comments()->where('deleted', 0)->count(),
            ]);
    }

    /** Set Release Informations on Game Change
     * @param $gameid
     */
    public static function setReleaseInfos($gameid)
    {
        $game = Game::find($gameid);

        $reltype = 99;
        $reldate = Carbon::create();

        //prüfen ob Techdemo existiert
        $gamefiles = GamesFile::whereGameId($gameid)
            ->where('release_type', '=', 1)
            ->orderBy('release_year', 'ASC')
            ->orderBy('release_month', 'ASC')
            ->orderBy('release_day', 'ASC')
            ->first();

        if ($gamefiles) {
            $reltype = $gamefiles->release_type;
            $reldate = Carbon::parse($gamefiles->release_year.'-'.$gamefiles->release_month.'-'.$gamefiles->release_day);
        }

        //Prüfen ob Demo vorhanden
        $gamefiles = GamesFile::whereGameId($gameid)
            ->where('release_type', '=', 2)
            ->orderBy('release_year', 'ASC')
            ->orderBy('release_month', 'ASC')
            ->orderBy('release_day', 'ASC')
            ->first();

        if ($gamefiles) {
            $reltype = $gamefiles->release_type;
            $reldate = Carbon::parse($gamefiles->release_year.'-'.$gamefiles->release_month.'-'.$gamefiles->release_day);
        }

        //Prüfen ob Vollversion vorhanden.
        $gamefiles = GamesFile::whereGameId($gameid)
            ->where('release_type', '=', 3)
            ->orderBy('release_year', 'ASC')
            ->orderBy('release_month', 'ASC')
            ->orderBy('release_day', 'ASC')
            ->first();

        if ($gamefiles) {
            $reltype = $gamefiles->release_type;
            $reldate = Carbon::parse($gamefiles->release_year.'-'.$gamefiles->release_month.'-'.$gamefiles->release_day);
        }

        if ($game->release_type == $reltype) {
            if (Carbon::parse($game->release_date) > $reldate) {
                Game::whereId($gameid)
                    ->update([
                        'release_date' => $reldate,
                    ]);
            }
        } else {
            Game::whereId($gameid)
                ->update([
                    'release_date' => $reldate,
                    'release_type' => $reltype,
                ]);
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Model|null|object|static
     */
    public static function getOnlineUserCount()
    {
        $users = \DB::table('user_online')
            ->selectRaw('COUNT(id) as online')
            ->where('created_at', '>=', Carbon::now()->addMinutes(-10))
            ->first();

        return $users;
    }

    /**
     * @param $where
     */
    public static function setOnline($where)
    {
        if (request()->isMethod('GET') && \Auth::check()) {
            UserOnline::updateOrInsert([
                'user_id' => \Auth::id(),
            ], [
                    'last_place' => UserOnline::publicPlace($where),
                    'created_at' => Carbon::now(),
                ]
            );
        }
    }

    /**
     * @param $thread_id
     * @return bool
     */
    public static function isThreadUnread($thread_id)
    {
        if (\Auth::check()) {
            $track = BoardThreadsTracker::where('thread_id', '=', $thread_id)
                ->where('user_id', '=', \Auth::id())->first();

            $thread = BoardThread::whereId($thread_id)->first();

            if ($track) {
                if (Carbon::parse($track->last_read)->timestamp < Carbon::parse($thread->last_created_at)->timestamp) {
                    return true;
                } else {
                    return false;
                }
            } else {
                return true;
            }
        } else {
            return false;
        }
    }

    /**
     * @param $thread_id
     */
    public static function setThreadViewDate($thread_id)
    {
        if (\Auth::check()) {
            $track = BoardThreadsTracker::updateOrInsert([
                'user_id'   => \Auth::id(),
                'thread_id' => $thread_id,
            ], [
                'last_read' => Carbon::now(),
            ]);
        }
    }

    /**
     * @param $gameid
     * @return string
     */
    public static function getReleaseDateFromGameId($gameid)
    {
        $game = Game::whereId($gameid)->first();

        if (is_null($game)) {
            return '';
        }

        if (Carbon::parse($game->release_date)->year == -1 || is_null($game->release_date)) {
            $releasedate = GamesFile::whereGameId($gameid)
                ->selectRaw('CONCAT(release_year, "-", LPAD(release_month, 2, "0"), "-", release_day) as reldate')
                ->orderBy('release_type', 'desc')
                ->orderBy('reldate', 'asc')
                ->first();

            if ($releasedate) {
                return Carbon::parse($releasedate->reldate)->toDateString();
            } else {
                return '';
            }
        } else {
            return Carbon::parse($game->release_date)->toDateString();
        }
    }

    /**
     * @param $gameid
     * @param bool $urlstyle
     * @return bool|string
     */
    public static function getDevelopersUrlList($gameid, $urlstyle = true)
    {
        $developers = GamesDeveloper::leftJoin('developer', 'developer.id', '=', 'games_developer.developer_id')
            ->where('games_developer.game_id', '=', $gameid)
            ->get();
        return $developers;
    }

    public static function getDevelopersList($gameid, $urlstyle = true)
    {
        $developers = GamesDeveloper::leftJoin('developer', 'developer.id', '=', 'games_developer.developer_id')
            ->where('games_developer.game_id', '=', $gameid)
            ->get();

        $res = '';
        foreach ($developers as $dev) {
            if ($urlstyle == true) {
                $res = $res.$dev->name.', ';
            } else {
                $res .= $dev->name.', ';
            }
        }

        $res = substr($res, 0, -2);

        return $res;
    }

    /**
     * @param $id
     * @return array
     */
    public static function getResourcePathArray($id)
    {
        $resource = \DB::table('resources')
            ->where('id', '=', $id)
            ->first();

        $res = [
            'type' => $resource->type,
            'cat'  => $resource->cat,
            'id'   => $id,
        ];

        return $res;
    }

    /**
     * @param $reason
     * @return mixed
     */
    public static function getObyxPoints($reason)
    {
        $obyx = \DB::table('obyx')
            ->where('reason', '=', $reason)
            ->first();

        return $obyx->value;
    }

    /**
     * @return mixed
     */
    public static function getGameViewsMax()
    {
        $v = Cache::flexible('max-game-views', array(CarbonInterval::minutes(1)->totalSeconds, CarbonInterval::minutes(1)->totalSeconds + 20), function () {
            return \DB::table('games')
            ->selectRaw('MAX(views) as maxviews')
            ->first();
        });


        return $v->maxviews;
    }

    /**
     * @param string $type
     */
    public static function getCommentsMax($type)
    {
        $v = \DB::table('comments')
            ->selectRaw('count(id) as maxviews')
            ->where('content_type', '=', \DB::raw("'".$type."'"))
            ->first();

        return $v->maxviews;
    }

    /**
     * @param $short
     * @return int|mixed
     */
    public static function langId_from_short($short)
    {
        $lang = \DB::table('languages')
            ->select('id')
            ->where('short', '=', $short)
            ->first();

        if ($lang) {
            return $lang->id;
        } else {
            return 0;
        }
    }

    /**
     * @param $developername
     * @return int|mixed
     */
    public static function developerId_from_developerName($developername)
    {
        $dev = \DB::table('developer')
            ->select('id')
            ->where('name', '=', $developername)
            ->first();

        if ($dev) {
            return $dev->id;
        } else {
            return 0;
        }
    }

    /**
     * @param $developername
     * @return int
     */
    public static function developer_add_and_get_developerId($developername)
    {
        $d = new Developer();
        $d->name = trim($developername);
        $d->user_id = \Auth::id();
        $d->save();

        return $d->id;
    }

    /** Return a list of the first letter of the column in the table
     * @param string $table
     * @param string $column
     */
    public static function getFirstLetterList($table, $column)
    {
        if(strlen($table) > 0 && strlen($column) > 0) {
            return DB::table($table)
            ->select(DB::raw("distinct substring(".$column.", 1, 1) as firstletter"))
            ->groupBy("firstletter")->get();
        }
        else {
            return [];
        }
    }

    public static function getTagTree(): array
    {
        $tags =
            DB::select(
                DB::raw("with recursive Tree as (select id,title,parent_id,0 as depth,title as fullpath from tags where parent_id is NULL union all select f.id,f.title,f.parent_id,dt.depth+1 as depth,concat(dt.fullpath, '/', f.title) as fullpath from tags f join Tree dt on f.parent_id = dt.id) select * from Tree order by fullpath;")->getValue(DB::getQueryGrammar())
            );
        $parents = [
            'top',
            'genre',
            'content',
            'about',
            'duration',
            'other',
            'language',
            'gameplay',
            'setting',
            'world',
            'resources',
            'map',
            'development',
            'community',
            'technical',
            'contest',
            'other',
            'fangame',
            'mood'
        ];
        return array("tags" => $tags, "parents" => $parents);
    }
}
