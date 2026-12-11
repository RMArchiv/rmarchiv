<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('resource_metadata_claims', function (Blueprint $table) {
            $table->unsignedBigInteger('supersedes_id')->nullable()->unique();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->unsignedBigInteger('withdrawn_by')->nullable();
            $table->string('withdrawal_reason',500)->nullable();
            $table->enum('withdrawn_from_status',['pending','accepted','rejected'])->nullable();
            $table->foreign('supersedes_id')->references('id')->on('resource_metadata_claims')->restrictOnDelete();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('withdrawn_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve the history and withdrawal barrier on application rollback.
    }
};
