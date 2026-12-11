<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('resource_metadata_claims', function (Blueprint $table) {
            $table->enum('kind',['maker','creator','license','tool_version','tool_compatibility'])->change();
        });
    }

    public function down(): void
    {
        // Preserve reviewed evidence on application rollback.
    }
};
