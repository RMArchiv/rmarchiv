<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('resource_metadata_claims', function (Blueprint $table) {
            $table->char('recorded_by_pseudonym',64)->nullable()->after('recorded_by');
            $table->char('reviewed_by_pseudonym',64)->nullable()->after('reviewed_by');
            $table->char('published_by_pseudonym',64)->nullable()->after('published_by');
            $table->char('withdrawn_by_pseudonym',64)->nullable()->after('withdrawn_by');
            // No backfill: accepted legacy rows are not proof of independent publication.
            $table->timestamp('publication_verified_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        // Forward-only preservation: deleted-account attribution must survive application rollback.
    }
};
