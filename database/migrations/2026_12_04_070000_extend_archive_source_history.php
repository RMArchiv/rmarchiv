<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archive_sources', function (Blueprint $table) {
            $table->unsignedBigInteger('supersedes_id')->nullable()->unique();
            $table->unsignedBigInteger('withdrawn_by')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawal_reason',500)->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->foreign('supersedes_id')->references('id')->on('archive_sources')->restrictOnDelete();
            $table->foreign('withdrawn_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve historical evidence and withdrawal barriers.
    }
};
