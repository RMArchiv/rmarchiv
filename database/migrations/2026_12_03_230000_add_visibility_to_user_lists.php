<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_lists', function (Blueprint $table) {
            // Existing rows and legacy callers retain their public contract.
            $table->boolean('is_public')->default(true);
            $table->index(['user_id','is_public']);
        });
    }

    public function down(): void
    {
        // Do not drop visibility information: that could publish private lists.
    }
};
