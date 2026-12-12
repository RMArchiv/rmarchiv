<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not infer valid active approvals from a partially installed candidate.
        if (\Illuminate\Support\Facades\DB::table('lost_game_search_events')->exists()) {
            throw new \RuntimeException('Review existing lost-game history before installing the visibility guard.');
        }
        // Unreleased candidate: a declarative restrictive FK replaces the
        // trigger. Backups must contain no privileged SQL objects.
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('lost_register_public')->storedAs(
                'IF(deleted_at IS NULL AND is_banned = 0 AND internal_qa = 0 AND nsfw = 0, 1, 0)'
            )->invisible();
            $table->unique(['id','lost_register_public'], 'lost_register_visibility_key');
        });
        Schema::create('lost_game_visibility_guards', function (Blueprint $table) {
            $table->unsignedInteger('game_id')->primary();
            $table->unsignedTinyInteger('public_key')->default(1);
            $table->foreign(['game_id','public_key'], 'lost_register_public_fk')
                ->references(['id','lost_register_public'])->on('games')
                ->restrictOnUpdate()->restrictOnDelete();
        });
        // Enforce the constant guard key even for direct SQL inserts.
        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE lost_game_visibility_guards ADD CONSTRAINT lost_register_public_only CHECK (public_key = 1)'
        );
    }

    public function down(): void
    {
        // Preserve the guard and moderation history on code rollback.
    }
};
