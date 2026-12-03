<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('developer_aliases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('developer_id');
            $table->string('name', 255);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['developer_id', 'name']);
            $table->index(['developer_id', 'published_at']);
            $table->foreign('developer_id')->references('id')->on('developer')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve curated historical names. Roll back application code, not archive data.
    }
};
