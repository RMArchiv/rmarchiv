<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A2: preserve the historical game/version IDs after physical catalog removal.
        // The user FK (cascade), unique replay key, checks and indexes remain intact.
        // PlaySessions validates and locks the live game and file on every mutation.
        DB::statement('ALTER TABLE play_sessions DROP FOREIGN KEY play_sessions_game_id_foreign, DROP FOREIGN KEY play_sessions_gamefile_id_foreign');
    }

    public function down(): void
    {
        // Do not discard retained history or reintroduce a catalog-delete cascade.
        // Disable collection before rolling back application code.
    }
};
