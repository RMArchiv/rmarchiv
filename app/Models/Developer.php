<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Models;

use App\Support\LegacyCatalogSearchable;
use Illuminate\Database\Eloquent\Model;

class Developer extends Model
{
    use \Venturecraft\Revisionable\RevisionableTrait;
    use LegacyCatalogSearchable;

    protected $table = 'developer';
    public $timestamps = true;

    protected $fillable = ['name', 'short', 'website_url', 'user_id'];
    protected $guarded = ['internal_qa'];
    protected $casts = ['internal_qa' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(function (Developer $developer) {
            if ($developer->isDirty('internal_qa')) {
                throw new \LogicException('Internal QA classification cannot be changed through the developer model.');
            }
        });
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        return \App\Support\DeveloperVisibility::apply($query,
            \App\Support\DeveloperVisibility::allowsInternalQa($viewer));
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public function toSearchableArray()
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
        ];
    }
}
