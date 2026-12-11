<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_resource_collections',function(Blueprint $table){
            $table->engine='InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title',120)->charset('utf8mb4');
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->index(['user_id','id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('user_resource_collection_items',function(Blueprint $table){
            $table->engine='InnoDB';
            $table->id();
            $table->unsignedBigInteger('collection_id');
            $table->unsignedInteger('resource_id');
            $table->timestamp('created_at');
            $table->unique(['collection_id','resource_id']);
            $table->index(['collection_id','id']);
            $table->foreign('collection_id')->references('id')->on('user_resource_collections')->cascadeOnDelete();
            $table->foreign('resource_id')->references('id')->on('resources')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Never erase personal data through application rollback.
    }
};
