<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_duplicate_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('left_check_id');
            $table->unsignedBigInteger('right_check_id');
            $table->unsignedInteger('left_file_id');
            $table->unsignedInteger('right_file_id');
            $table->enum('decision', ['same_content', 'distinct_release', 'needs_investigation']);
            $table->string('reason', 500);
            $table->unsignedBigInteger('revision')->default(1);
            $table->unsignedInteger('recorded_by');
            $table->timestamp('created_at');
            $table->foreign('left_check_id')->references('id')->on('archive_file_checks')->restrictOnDelete();
            $table->foreign('right_check_id')->references('id')->on('archive_file_checks')->restrictOnDelete();
            $table->foreign('left_file_id')->references('id')->on('games_files')->restrictOnDelete();
            $table->foreign('right_file_id')->references('id')->on('games_files')->restrictOnDelete();
            $table->index(['left_file_id', 'right_file_id', 'id']);
            $table->index(['recorded_by', 'id']);
        });
    }

    public function down(): void
    {
        // Preserve the append-only review history.
    }
};
