<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $genesis=app(\App\Services\DatabaseErasureJournal::class)->newGenesis();
        Schema::create('privacy_erasure_journal', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('sequence')->primary();
            // Deliberately no FK: the tombstone outlives physical account deletion.
            $table->unsignedBigInteger('account_ref');
            $table->char('identity', 64);
            $table->string('scope', 16);
            $table->unsignedBigInteger('generation');
            $table->unsignedBigInteger('recorded_epoch');
            $table->char('previous_digest', 64);
            $table->char('digest', 64);
        });
        // A newly migrated pre-journal backup must not impersonate an older
        // snapshot of this journal. Every initialization has its own origin.
        DB::table('privacy_erasure_journal')->insert($genesis);
    }

    public function down(): void
    {
        // Never drop surviving tombstones on an application rollback.
    }
};
