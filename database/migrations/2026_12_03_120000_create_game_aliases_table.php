<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_aliases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('game_id');
            $table->string('name', 255);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['game_id', 'name']);
            $table->index(['game_id', 'published_at']);
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve curated historical names. Roll back application code, not archive data.
    }
};
