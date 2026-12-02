<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_attachments', function (Blueprint $table) {
            $table->enum('context', ['news', 'report', 'game', 'event', 'comment', 'list'])->change();
            $table->unsignedInteger('comment_id')->nullable();
            $table->unsignedInteger('list_id')->nullable();
            $table->foreign('comment_id')->references('id')->on('comments')->nullOnDelete();
            $table->foreign('list_id')->references('id')->on('user_lists')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve private media bindings and historical data on rollback.
    }
};
