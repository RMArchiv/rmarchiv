<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The historical news schema only permits 255 characters, although
        // the application accepts 9999. Existing installations may already
        // have sufficient VARCHAR or TEXT capacity; never narrow them.
        foreach (Schema::getColumns('news') as $column) {
            if (in_array($column['name'], ['news_md', 'news_html'], true)
                && preg_match('/\Avarchar\((\d+)\)\z/i', $column['type'], $matches)
                && (int) $matches[1] < 9999) {
                Schema::table('news', function (Blueprint $table) use ($column) {
                    $field = $table->text($column['name'])->nullable($column['nullable']);
                    if ($column['collation']) {
                        $field->collation($column['collation']);
                    }
                    $field->change();
                });
            }
        }

        // Match the historical deployed LONGTEXT capacity for comments.
        // Keep the existing application limits for newly submitted comments.
        foreach (Schema::getColumns('comments') as $column) {
            if (in_array($column['name'], ['comment_md', 'comment_html'], true)
                && preg_match('/\Avarchar\(\d+\)\z|\A(?:tinytext|text|mediumtext)\z/i', $column['type'])) {
                Schema::table('comments', function (Blueprint $table) use ($column) {
                    $field = $table->longText($column['name'])->nullable($column['nullable']);
                    if ($column['collation']) {
                        $field->collation($column['collation']);
                    }
                    $field->change();
                });
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: narrowing could truncate archived content.
    }
};
