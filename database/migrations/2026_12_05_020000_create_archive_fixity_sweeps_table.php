<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('archive_fixity_sweeps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('run_uuid')->unique();
            $table->unsignedInteger('upper_file_id');
            $table->unsignedInteger('cursor')->default(0);
            $table->unsignedBigInteger('attempts')->default(0);
            $table->unsignedBigInteger('processed')->default(0);
            $table->unsignedBigInteger('findings')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('last_attempt_at');
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        // Preserve the internal recurring sweep audit and resumable cursor.
    }
};
