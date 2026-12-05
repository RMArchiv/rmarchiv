<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archive_sources', function (Blueprint $table) {
            $table->unsignedBigInteger('original_check_id')->nullable();
            $table->foreign('original_check_id')->references('id')->on('archive_file_checks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve historical evidence and its immutable observation reference.
    }
};
