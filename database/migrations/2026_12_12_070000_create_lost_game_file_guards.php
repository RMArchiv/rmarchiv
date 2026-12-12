<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('lost_game_search_events')->exists()) {
            throw new \RuntimeException('Review existing register history before installing file guards.');
        }
        Schema::table('games_files', function (Blueprint $table) {
            $table->unsignedTinyInteger('lost_register_available')->storedAs(
                'IF(deleted_at IS NULL AND forbidden = 0, 1, 0)'
            )->invisible();
            $table->unique(['id','game_id','lost_register_available'], 'lost_register_file_key');
        });
        Schema::create('lost_game_file_guards', function (Blueprint $table) {
            $table->unsignedInteger('game_id')->primary();
            $table->unsignedInteger('gamefile_id');
            // Legacy games_files.game_id is signed, unlike games.id.
            $table->integer('file_game_id');
            $table->unsignedTinyInteger('available_key')->default(1);
            $table->unsignedBigInteger('recovered_event_id')->unique();
            $table->foreign('game_id')->references('game_id')->on('lost_game_visibility_guards')->restrictOnDelete();
            $table->foreign('recovered_event_id')->references('id')->on('lost_game_search_events')->restrictOnDelete();
            $table->foreign(['gamefile_id','file_game_id','available_key'],'lost_register_file_fk')
                ->references(['id','game_id','lost_register_available'])->on('games_files')
                ->restrictOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE lost_game_file_guards ADD CONSTRAINT lost_register_file_available CHECK (available_key = 1 AND file_game_id = game_id)');
    }

    public function down(): void
    {
        // Preserve the barrier and moderation history on code rollback.
    }
};
