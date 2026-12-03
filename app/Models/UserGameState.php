<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class UserGameState extends Model
{
    public const STATUSES = ['planned','playing','completed','abandoned','played'];

    protected $table = 'user_game_states';
    // All reads/writes of private notes go through PersonalLibrary, which handles
    // lossless UTF-8 transport over the historical database connection.
    protected $fillable = ['status','favorite','note'];
    protected $casts = ['favorite'=>'boolean'];
    // Never implicitly serialize the owner's private fields into a public response.
    protected $hidden = ['id','user_id','game_id','status','favorite','note','created_at','updated_at','user','game'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
