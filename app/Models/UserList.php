<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Class UserList.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $desc_html
 * @property string $desc_md
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereUserId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereTitle($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereDescHtml($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereDescMd($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereCreatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\UserList whereUpdatedAt($value)
 * @mixin \Eloquent
 * @property-read \Illuminate\Database\Eloquent\Collection|\Venturecraft\Revisionable\Revision[] $revisionHistory
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserListItem[] $listitems
 * @property-read \App\Models\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\UserList newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\UserList newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\UserList query()
 */
class UserList extends Model
{
    use \Venturecraft\Revisionable\RevisionableTrait {
        revisionHistory as private legacyRevisionHistory;
    }
    public $timestamps = true;
    protected $table = 'user_lists';
    protected $fillable = [
        'user_id',
        'title',
        'desc_html',
        'desc_md',
    ];

    protected $attributes = ['is_public'=>true];
    protected $casts = ['is_public'=>'boolean'];
    protected $hidden = ['is_public'];

    public function newEloquentBuilder($query)
    {
        return new \App\Models\Builders\CollectionBuilder($query);
    }

    public function revisionHistory()
    {
        return $this->legacyRevisionHistory()
            ->select(['id','revisionable_type','revisionable_id','user_id','key','created_at','updated_at'])
            ->selectRaw('CAST(old_value AS BINARY) AS old_value, CAST(new_value AS BINARY) AS new_value');
    }

    public static function classRevisionHistory($limit = 100, $order = 'desc')
    {
        return \Venturecraft\Revisionable\Revisionable::newModel()
            ->where('revisionable_type',static::class)
            ->whereIn('revisionable_id', static::publiclyVisible()->select('user_lists.id'))
            ->select(['id','revisionable_type','revisionable_id','user_id','key','created_at','updated_at'])
            ->selectRaw('CAST(old_value AS BINARY) AS old_value, CAST(new_value AS BINARY) AS new_value')
            ->orderBy('updated_at',$order)->limit($limit)->get();
    }

    public const QA_PREFIX = 'RMArchiv-QA-TEST-';

    public function isQaFixture(): bool
    {
        return strncasecmp((string)$this->title, self::QA_PREFIX, strlen(self::QA_PREFIX)) === 0;
    }

    public function isPubliclyVisible(): bool
    {
        return $this->is_public && !$this->isQaFixture();
    }

    public function scopePubliclyVisible($query)
    {
        return $query->where('user_lists.is_public', true)
            ->where('user_lists.title', 'not like', self::QA_PREFIX.'%');
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        if ($viewer?->isBanned()) return $query->whereRaw('1 = 0');
        return $query->where(function ($q) use ($viewer) {
            $q->where(fn ($public) => $public->publiclyVisible());
            if ($viewer) $q->orWhere('user_id',$viewer->id);
        });
    }

    protected $guarded = [];

    public function listitems()
    {
        return $this->hasMany('App\Models\UserListItem', 'list_id', 'id');
    }

    public function user()
    {
        return $this->hasOne('App\Models\User', 'id', 'user_id');
    }
}
