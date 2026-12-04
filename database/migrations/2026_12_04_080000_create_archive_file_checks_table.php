<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_file_checks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('gamefile_id');
            $table->uuid('request_key');
            $table->enum('status',['reference','matched','mismatch','missing','unreadable','limit','changed']);
            $table->char('sha256',64)->nullable();
            $table->unsignedBigInteger('byte_size')->nullable();
            $table->char('snapshot',64)->nullable();
            $table->timestamp('checked_at');
            $table->unique(['gamefile_id','request_key']);
            $table->index(['gamefile_id','id']);
            $table->index(['sha256','byte_size']);
            $table->foreign('gamefile_id')->references('id')->on('games_files')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve first observations and later integrity receipts.
    }
};
