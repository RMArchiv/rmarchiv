<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('play_session_credits', function (Blueprint $table) {
            $table->unsignedBigInteger('session_id');
            $table->unsignedInteger('sequence');
            $table->unsignedBigInteger('start_epoch');
            $table->unsignedBigInteger('end_epoch');
            $table->primary(['session_id','sequence']);
            $table->foreign('session_id')->references('id')->on('play_sessions')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE play_session_credits ADD CONSTRAINT play_credit_interval_valid CHECK (end_epoch > start_epoch AND end_epoch - start_epoch <= 45 AND sequence > 0)');
    }

    public function down(): void
    {
        // A2: preserve credited intervals and session history on code rollback.
    }
};
