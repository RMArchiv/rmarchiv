<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_restore_epoch', function (Blueprint $table) {
            $table->engine='InnoDB';
            $table->unsignedTinyInteger('id')->primary();
            $table->string('epoch',64)->nullable();
            $table->timestamp('cleared_at')->nullable();
        });
        // A deployment is never armed by migration. Only disposable test
        // schemas receive the explicitly isolated fixture epoch.
        $test=app()->environment('testing') && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && DB::connection()->getDatabaseName()==='rmarchiv_test'
            && in_array(DB::connection()->getConfig('host'),['127.0.0.1','rmarchiv-test-db'],true)
            && DB::connection()->getConfig('username')==='rmarchiv_test';
        DB::table('backup_restore_epoch')->insert([
            'id'=>1,'epoch'=>$test?config('backup.restore_epoch'):null,
            'cleared_at'=>$test?now():null,
        ]);
    }

    public function down(): void
    {
        throw new \RuntimeException('Backup restore security schema is forward-only.');
    }
};
