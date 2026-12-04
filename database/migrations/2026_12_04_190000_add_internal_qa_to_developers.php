<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('developer', function (Blueprint $table) {
            $table->boolean('internal_qa')->default(false);
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Internal QA classification must be preserved.');
    }
};
