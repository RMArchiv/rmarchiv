<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('resource_metadata_claims', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('resource_id');
            $table->enum('kind',['maker','creator','license']);
            $table->unsignedInteger('maker_id')->nullable();
            $table->string('label',255)->nullable();
            $table->string('source_label',255);
            $table->string('source_url',2048)->nullable();
            $table->text('evidence');
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->enum('status',['pending','accepted','rejected','withdrawn'])->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['resource_id','status','kind'],'resource_metadata_projection');
            $table->foreign('resource_id')->references('id')->on('resources')->restrictOnDelete();
            $table->foreign('maker_id')->references('id')->on('makers')->nullOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Forward-only preservation: rolling back application code must not erase claims.
    }
};
