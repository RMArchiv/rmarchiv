<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_list_items', function (Blueprint $table) {
            $table->unsignedBigInteger('position')->nullable();
            $table->index(['list_id','content_type','content_id'],'collection_item_lookup');
        });
    }

    public function down(): void
    {
        // Preserve the owner's custom order, including legacy duplicate rows.
    }
};
