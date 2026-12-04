<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Models;

use GeneaLabs\LaravelModelCaching\Traits\Cachable;
use Illuminate\Contracts\Database\Query\Builder;
use App\Support\LegacyCatalogSearchable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Class Game.
 *
 * @property int $id
 * @property string $title
 * @property string $subtitle
 * @property string $desc_md
 * @property string $desc_html
 * @property string $website_url
 * @property int $user_id
 * @property int $views
 * @property string $release_date
 * @property int $maker_id
 * @property int $lang_id
 * @property string $deleted_at
 * @property int $atelier_id
 * @property string $makerpendium_article
 * @property int $invisible_on_start_page
 * @property int $client_visible
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereTitle($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereSubtitle($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereDescMd($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereDescHtml($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereWebsiteUrl($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereUserId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereViews($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereReleaseDate($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereMakerId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereLangId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereDeletedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereCreatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereUpdatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereMakerpeniumArticle($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereInvisibleOnStartPage($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereClientVisible($value)
 * @mixin \Eloquent
 * @property-read \App\Models\User $user
 * @property-read \App\Models\Maker $maker
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\GamesDeveloper[] $developer
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Developer[] $developers
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Screenshot[] $screenshots
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Comment[] $comments
 * @property-read mixed $votes
 * @property-read \App\Models\Language $language
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\GamesFile[] $gamefiles
 * @property string $youtube
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereYoutube($value)
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\TagRelation[] $tags
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserCredit[] $credits
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\GamesAward[] $awards
 * @property-read \Illuminate\Database\Eloquent\Collection|\Spatie\Activitylog\Models\Activity[] $activity
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\GamesCoupdecoeur[] $cdcs
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereAtelierId($value)
 * @property int $release_type
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereReleaseType($value)
 * @property int $voteup
 * @property int $votedown
 * @property string $avg
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereAvg($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereComments($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereVotedown($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Game whereVoteup($value)
 * @property-read \Illuminate\Database\Eloquent\Collection|\Venturecraft\Revisionable\Revision[] $revisionHistory
 * @property string $desc_md_translation
 * @property int $license_id
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game whereDescMdTranslation($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game whereLicenseId($value)
 * @property-read \App\Models\License $license
 * @property int $is_banned
 * @property string $is_banned_reason
 * @property string $is_banned_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game whereIsBanned($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game whereIsBannedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Game whereIsBannedReason($value)
 */
class Game extends Model
{
    use \Venturecraft\Revisionable\RevisionableTrait;
    //use Translatable;
    use LogsActivity;
    use LegacyCatalogSearchable;

    protected static $logAttributes = [
        'title',
        'subtitle',
        'desc_md',
        'website_url',
        'user_id',
        'maker_id',
        'lang_id',
        'atelier_id',
        'makerpendium_article',
    ];
    public $timestamps = true;
    protected $table = 'games';
    protected $fillable = [
        'title',
        'subtitle',
        'desc_md',
        'desc_html',
        'website_url',
        'user_id',
        'views',
        'release_date',
        'maker_id',
        'lang_id',
        'atelier_id',
        'release_type',
        'voteup',
        'votedown',
        'avg',
        'comments',
        'license_id',
        'makerpendium_article',
        'invisible_on_start_page',
        'client_visible'
    ];
    protected $hidden = [
        'votes',
    ];

    protected $guarded = ['internal_qa'];
    protected $casts = ['internal_qa' => 'boolean'];
    protected $appends = ['votes'];
    //protected $translatableAttributes = ['desc_md'];

    protected static function booted(): void
    {
        static::updating(function (Game $game) {
            if ($game->isDirty('internal_qa')) {
                throw new \LogicException('Internal QA classification cannot be changed through the game model.');
            }
        });
    }

    public function scopeCatalogVisible($query, bool $allowNsfw = false)
    {
        return \App\Support\GameVisibility::apply($query, $allowNsfw);
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        return \App\Support\GameVisibility::apply($query,
            \App\Support\GameVisibility::allowsNsfw($viewer),
            \App\Support\GameVisibility::allowsInternalQa($viewer));
    }

    public function user()
    {
        return $this->hasOne('App\Models\User', 'id', 'user_id');
    }

    public function maker()
    {
        return $this->hasOne('App\Models\Maker', 'id', 'maker_id');
    }

    public function developers()
    {
        return $this->hasMany('App\Models\GamesDeveloper', 'game_id', 'id');
    }

    /** Resolve developer labels through the authoritative visibility boundary for this request. */
    public function visibleCatalogDevelopers(?User $viewer): \Illuminate\Database\Eloquent\Collection
    {
        return Developer::visibleTo($viewer)
            ->whereIn('id', DB::table('games_developer')->where('game_id', $this->id)->whereNull('deleted_at')->select('developer_id'))
            ->orderBy('id')->get(['id', 'name']);
    }

    /** Public developer labels, with no user relation or per-row query. */
    public function catalogDevelopers()
    {
        return $this->hasManyThrough(Developer::class, GamesDeveloper::class,
            'game_id', 'id', 'id', 'developer_id')
            ->whereNull('games_developer.deleted_at')->whereNull('developer.deleted_at')
            ->when(!\App\Support\DeveloperVisibility::allowsInternalQa(auth()->user()),
                fn ($query) => $query->where('developer.internal_qa', 0))
            ->select('developer.id', 'developer.name')->orderBy('games_developer.id');
    }

    public function scopeWithCatalogRows($query)
    {
        return $query->with([
            'maker:id,title,short', 'language:id,name,short',
            'gamefiles' => fn ($files) => $files->select('id', 'game_id', 'release_type',
                'release_year', 'release_month', 'release_day', 'deleted_at', 'forbidden', 'release_version')
                ->with('gamefiletype:id,title,short'),
            'tags.tag:id,title', 'cdcs:id,game_id', 'catalogDevelopers',
        ]);
    }

    /** Preserve legacy release-date fallback using the already-loaded files. */
    public function catalogReleaseDate(): string
    {
        try {
            if ($this->release_date && \Carbon\Carbon::parse($this->release_date)->year !== -1) {
                return (string) $this->release_date;
            }
            $file = $this->gamefiles->reject(fn ($file) => $file->trashed())
                ->sortBy([['release_type', 'desc'], ['release_year', 'asc'],
                    ['release_month', 'asc'], ['release_day', 'asc']])->first();
            return $file ? \Carbon\Carbon::parse(sprintf('%04d-%02d-%02d',
                $file->release_year, $file->release_month, $file->release_day))->toDateString() : '';
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            return '';
        }
    }

    public function screenshots()
    {
        return $this->hasMany('App\Models\Screenshot');
    }

    public function getVotesAttribute()
    {
        $votes = \App\Support\GameReviews::validVotes($this->comments()->getQuery()->without('user'))
            ->select(['id','user_id','vote_up','vote_down','created_at','deleted','deleted_at'])
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return self::votesFromVisibleComments($votes);
    }

    /** Latest valid, non-moderated vote per user, with id as a deterministic tie breaker. */
    public static function votesFromVisibleComments(\Illuminate\Support\Collection $comments): array
    {
        return self::summarizeVotes(\App\Support\GameReviews::current($comments));
    }

    private static function summarizeVotes($newCommentVotesPerUser): array
    {
        $vote['up'] = 0;
        $vote['down'] = 0;
        foreach ($newCommentVotesPerUser as $comment) {
            $vote['up'] += $comment['vote_up'];
            $vote['down'] += $comment['vote_down'];
        }

        $sum = $vote['up'] + $vote['down'];
        if($sum >= 1){
            $vote['avg'] = @round(($vote['up'] - $vote['down']) / ($vote['up'] + $vote['down']), 2);
        }else{
            $vote['avg'] = 0;
        }
        return $vote;
    }

    public function comments()
    {
        return $this->hasMany('App\Models\Comment', 'content_id', 'id')->Where('content_type', '=', \DB::raw("'game'"))->with('user');
    }

    public function language()
    {
        return $this->hasOne('App\Models\Language', 'id', 'lang_id');
    }

    public function gamefiles()
    {
        return $this->hasMany('App\Models\GamesFile', 'game_id', 'id')
            ->orderBy('release_type', 'desc')
            ->orderBy('release_year', 'desc')
            ->orderBy('release_month', 'desc')
            ->orderBy('release_day', 'desc')
            ->with('gamefiletype')
            ->withTrashed();
    }

    public function tagCount()
    {
        return $this->tags()
            ->selectRaw('id, count(*) as tagcount')
            ->groupBy('id');
    }

    public function tags()
    {
        return $this->hasMany('App\Models\TagRelation', 'content_id', 'id')->Where('content_type', '=', \DB::raw("'game'"))->with('tag');
    }

    public function credits()
    {
        return $this->hasMany('App\Models\UserCredit', 'game_id', 'id');
    }

    public function awards()
    {
        return $this->hasMany('App\Models\GamesAward', 'game_id', 'id')->Where('place', '<=', 3);
    }

    public function cdcs()
    {
        return $this->hasMany('App\Models\GamesCoupdecoeur', 'game_id', 'id');
    }

    /**
     * Get the indexable data array for the model.
     *
     * @return array
     */
    public function toSearchableArray()
    {
        return [
            'id'       => $this->id,
            'title'    => $this->title,
            'subtitle' => $this->subtitle,
        ];
    }

    public function license()
    {
        return $this->hasOne('App\Models\License', 'id', 'license_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults();
    }
}
