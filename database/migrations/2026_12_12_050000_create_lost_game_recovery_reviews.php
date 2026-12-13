<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lost_game_search_events', function (Blueprint $table) {
            $table->enum('state', ['pending', 'searching', 'rejected', 'withdrawn', 'recovered'])->change();
        });
        Schema::create('lost_game_recovery_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Stable incarnation identity survives backup, never derived from a recycled ID.
            $table->uuid('retention_nonce')->default(new \Illuminate\Database\Query\Expression('(UUID())'))->unique();
            $table->unsignedBigInteger('search_event_id');
            $table->unsignedBigInteger('hint_id');
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->unsignedBigInteger('proposed_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->unsignedBigInteger('recovered_event_id')->nullable()->unique();
            $table->unsignedBigInteger('approval_check_id')->nullable();
            $table->enum('state', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamp('created_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['search_event_id', 'state']);
            $table->foreign('search_event_id')->references('id')->on('lost_game_search_events')->restrictOnDelete();
            $table->foreign('hint_id')->references('id')->on('lost_game_recovery_hints')->restrictOnDelete();
            $table->foreign('source_id')->references('id')->on('archive_sources')->restrictOnDelete();
            $table->foreign('proposed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('recovered_event_id')->references('id')->on('lost_game_search_events')->restrictOnDelete();
            $table->foreign('approval_check_id')->references('id')->on('archive_file_checks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve historical moderation and evidence links.
    }
};
