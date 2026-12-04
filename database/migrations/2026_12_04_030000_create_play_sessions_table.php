<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('play_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('gamefile_id');
            $table->uuid('session_key');
            $table->enum('state',['active','paused','ended','expired','superseded']);
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('last_sequence')->default(0);
            $table->enum('last_event',['start','heartbeat','pause','resume','end']);
            $table->unsignedBigInteger('started_at_epoch');
            $table->unsignedBigInteger('last_seen_epoch');
            $table->timestamps();
            $table->unique(['user_id','session_key']);
            $table->index(['user_id','state']);
            $table->index(['user_id','game_id','gamefile_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
            $table->foreign('gamefile_id')->references('id')->on('games_files')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE play_sessions ADD CONSTRAINT play_session_state_valid CHECK (state IN ('active','paused','ended','expired','superseded')), ADD CONSTRAINT play_session_event_valid CHECK (last_event IN ('start','heartbeat','pause','resume','end')), ADD CONSTRAINT play_session_seconds_valid CHECK (seconds <= 43200), ADD CONSTRAINT play_session_time_valid CHECK (last_seen_epoch >= started_at_epoch)");
    }

    public function down(): void
    {
        // Retain private session data. Disable the feature before code rollback.
    }
};
