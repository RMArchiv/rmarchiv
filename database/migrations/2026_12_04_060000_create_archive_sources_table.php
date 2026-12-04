<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_sources', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('gamefile_id')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->enum('kind',['website','release','original_file','other']);
            $table->string('source_label',255);
            $table->string('source_url',2048)->nullable();
            $table->text('evidence');
            $table->string('original_name',255)->nullable();
            $table->date('source_date')->nullable();
            $table->enum('status',['pending','approved','rejected'])->default('pending');
            $table->enum('visibility',['private','public'])->default('private');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['game_id','status','visibility']);
            $table->foreign('game_id')->references('id')->on('games')->restrictOnDelete();
            $table->foreign('gamefile_id')->references('id')->on('games_files')->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve recorded preservation evidence on code rollback.
    }
};
