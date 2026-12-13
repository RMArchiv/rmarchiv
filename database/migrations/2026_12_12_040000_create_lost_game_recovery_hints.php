<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_game_recovery_hints', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Stable incarnation identity survives backup, never derived from a recycled ID.
            $table->uuid('retention_nonce')->default(new \Illuminate\Database\Query\Expression('(UUID())'))->unique();
            $table->unsignedBigInteger('search_event_id');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->text('hint');
            $table->timestamp('created_at');
            $table->unique(['search_event_id', 'submitted_by']);
            $table->foreign('search_event_id')->references('id')->on('lost_game_search_events')->restrictOnDelete();
            $table->foreign('submitted_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve submitted evidence on code rollback.
    }
};
