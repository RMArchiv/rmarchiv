<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_attachments', function (Blueprint $table) {
            $table->enum('context', ['news', 'report', 'game', 'event'])->change();
            $table->unsignedInteger('game_id')->nullable();
            $table->unsignedInteger('event_id')->nullable();
            $table->timestamp('bound_at')->nullable();
            $table->foreign('game_id')->references('id')->on('games')->nullOnDelete();
            $table->foreign('event_id')->references('id')->on('events')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve private media bindings when rolling back code.
    }
};
