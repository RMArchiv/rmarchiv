<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_qa_audit', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->unsignedInteger('game_id');
            $table->boolean('old_value');
            $table->boolean('new_value');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_label', 255);
            $table->text('reason');
            $table->timestamp('created_at');
            // No foreign keys: the audit must survive later account/game removal.
            $table->index(['game_id', 'id']);
            $table->index(['actor_id', 'id']);
        });
    }

    public function down(): void
    {
        // Audit history is intentionally retained on application rollback.
    }
};
