<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing installations already use VARCHAR(1024); fresh installations
        // still inherit VARCHAR(255) from the historical migration.
        foreach (Schema::getColumns('shoutbox') as $column) {
            if (in_array($column['name'], ['shout_md', 'shout_html'], true)
                && preg_match('/\Avarchar\((\d+)\)\z/i', $column['type'], $matches)
                && (int) $matches[1] < 1024) {
                Schema::table('shoutbox', function (Blueprint $table) use ($column) {
                    $table->string($column['name'], 1024)->change();
                });
            }
        }
    }

    public function down(): void
    {
        // Deliberately do not narrow existing columns or truncate stored messages.
    }
};
