<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('qa_duplicate_fixture_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->enum('action', ['created', 'cleaned']);
            $table->string('actor_label');
            $table->json('evidence');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        // Preserve the lifecycle audit, including removed synthetic review receipts.
    }
};
