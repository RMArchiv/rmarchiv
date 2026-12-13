<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_game_search_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Stable incarnation identity survives backup, never derived from a recycled ID.
            $table->uuid('retention_nonce')->default(new \Illuminate\Database\Query\Expression('(UUID())'))->unique();
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('revision');
            $table->enum('state', ['pending', 'searching', 'rejected', 'withdrawn']);
            $table->unsignedBigInteger('actor_id')->nullable();
            // Null for non-affirmative historical/withdrawal events.
            $table->string('restore_epoch',64)->nullable();
            $table->timestamp('created_at');
            $table->unique(['game_id', 'revision']);
            $table->foreign('game_id')->references('id')->on('games')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve moderation history on code rollback.
    }
};
