<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Never silently adopt a legacy permission with unknown grants.
        if (DB::table('user_permissions')->where('name','backup')->exists()) {
            throw new \RuntimeException('Reserved Backup permission already exists. Review before migration.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('backup_token_hash',64)->nullable()->unique();
            $table->timestamp('backup_token_created_at')->nullable();
            $table->timestamp('backup_token_last_used_at')->nullable();
        });
        Schema::create('backup_permission_audit', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('granted');
            $table->timestamp('created_at');
            $table->index(['target_user_id','id']);
        });
        // No role assignments, no default grants and no token creation.
        DB::table('user_permissions')->insert([
            'name'=>'backup','display_name'=>'Backup',
            'description'=>'Explicit direct Backup permission',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function down(): void
    {
        // Keep audit and credential metadata on code rollback. A schema
        // removal would discard security evidence and requires a separate plan.
        throw new \RuntimeException('Backup security schema is forward-only.');
    }
};
