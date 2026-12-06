<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('internal_qa_developer_audit', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('developer_id')->index();
            $table->boolean('old_value');
            $table->boolean('new_value');
            $table->string('reason');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        // Preserve the classification audit on application rollback.
    }
};
