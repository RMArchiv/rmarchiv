<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The existing nullable parent_id is the canonical hierarchy. Do not
        // rewrite existing tags, infer a root, or classify existing games.
        Schema::table('tags', function (Blueprint $table): void {
            $table->index('parent_id', 'tags_genre_parent_lookup');
        });
        Schema::create('genre_taxonomy_state', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('revision')->default(0);
        });
        DB::table('genre_taxonomy_state')->insert(['id'=>1,'revision'=>0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('genre_taxonomy_state');
        Schema::table('tags', function (Blueprint $table): void {
            $table->dropIndex('tags_genre_parent_lookup');
        });
        // Keep all operator-curated parent_id relationships.
    }
};
