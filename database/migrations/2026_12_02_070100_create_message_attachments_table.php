<?php

use Cmgmyr\Messenger\Models\Message;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_attachments', function (Blueprint $table) {
            $table->string('filename', 50)->primary();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('message_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'message_id', 'created_at'], 'message_attachment_drafts');
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('message_id')->references('id')->on((new Message())->getTable())->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve private media ownership on code rollback.
    }
};
