<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_manual_playtimes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('seconds');
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['user_id','game_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
        });
        // Non-strict legacy connection: retain a database-level upper bound.
        DB::statement('ALTER TABLE user_manual_playtimes ADD CONSTRAINT manual_playtime_seconds_valid CHECK (seconds BETWEEN 0 AND 315360000), ADD CONSTRAINT manual_playtime_revision_valid CHECK (revision >= 1)');
    }

    public function down(): void
    {
        // Never erase private recorded times by rolling back schema.
    }
};
