<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playtime_community_consents', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('policy_version');
            $table->unsignedBigInteger('revision');
            $table->timestamp('changed_at');
            $table->index(['enabled','policy_version']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve the consent and revocation barrier on rollback.
    }
};
