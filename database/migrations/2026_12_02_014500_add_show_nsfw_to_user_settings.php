<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_settings', 'show_nsfw')) {
            Schema::table('user_settings', function (Blueprint $table) {
                $table->boolean('show_nsfw')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Preserve recorded choices; rolling back application code ignores the column.
    }
};
