<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alias_audit', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->enum('kind', ['game', 'developer']);
            $table->unsignedInteger('parent_id');
            $table->unsignedBigInteger('alias_id');
            $table->unsignedBigInteger('actor_id');
            $table->enum('action', ['create', 'edit', 'publish', 'revoke']);
            $table->string('name', 255);
            $table->text('source_note');
            $table->timestamp('created_at');
            $table->index(['kind', 'parent_id', 'id']);
            $table->index(['kind', 'alias_id', 'id']);
        });
    }

    public function down(): void
    {
        // Preserve the private audit trail, even when the application is rolled back.
    }
};
