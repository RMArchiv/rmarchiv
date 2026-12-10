<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('board_read_states', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('thread_id');
            $table->timestamp('legacy_before')->nullable();
            $table->unsignedInteger('legacy_max_post_id')->default(0);
            $table->primary(['user_id', 'thread_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('thread_id')->references('id')->on('board_threads')->cascadeOnDelete();
        });
        Schema::create('board_read_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('thread_id');
            $table->unsignedInteger('post_id');
            $table->primary(['user_id', 'post_id']);
            $table->foreign(['user_id', 'thread_id'])->references(['user_id', 'thread_id'])
                ->on('board_read_states')->cascadeOnDelete();
            $table->foreign('post_id')->references('id')->on('board_posts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_read_posts');
        Schema::dropIfExists('board_read_states');
    }
};
