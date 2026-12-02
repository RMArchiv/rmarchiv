<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_attachments', function (Blueprint $table) {
            $table->string('filename', 50)->primary();
            $table->unsignedBigInteger('user_id');
            $table->enum('context', ['news', 'report']);
            $table->unsignedInteger('news_id')->nullable();
            $table->unsignedInteger('report_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'context', 'created_at'], 'content_attachment_drafts');
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('news_id')->references('id')->on('news')->restrictOnDelete();
            $table->foreign('report_id')->references('id')->on('user_reports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve ownership and publication information on code rollback.
    }
};
