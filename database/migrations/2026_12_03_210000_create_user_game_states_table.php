<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_game_states', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('game_id');
            $table->enum('status', ['planned','playing','completed','abandoned','played'])->nullable();
            $table->boolean('favorite')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['user_id','game_id']);
            $table->index(['user_id','status','game_id']);
            $table->index(['user_id','favorite','game_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
        });
        // Legacy connection is non-strict: reject coerced enum/boolean values at the database boundary.
        DB::statement("ALTER TABLE user_game_states ADD CONSTRAINT library_status_valid CHECK (status IS NULL OR status IN ('planned','playing','completed','abandoned','played')), ADD CONSTRAINT library_favorite_valid CHECK (favorite IN (0,1))");
    }

    public function down(): void
    {
        // Deliberately retain private user data. Disable the feature and revert code.
    }
};
