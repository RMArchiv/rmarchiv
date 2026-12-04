<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Only the five text columns used for collection metadata and its
        // existing public revisions. Do not change the default connection,
        // table defaults, other columns, lengths or nullability.
        DB::statement('ALTER TABLE revisions
            MODIFY old_value TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
            MODIFY new_value TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL');
        DB::statement('ALTER TABLE user_lists
            MODIFY title VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            MODIFY desc_md VARCHAR(5000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            MODIFY desc_html VARCHAR(6000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
    }

    public function down(): void
    {
        // Never narrow the character set: that would destroy supplementary
        // characters already stored in collections or revision history.
    }
};
