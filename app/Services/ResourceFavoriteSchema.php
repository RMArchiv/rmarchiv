<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/** An older schema may lack both the migration and table, never just one. */
final class ResourceFavoriteSchema
{
    public const MIGRATION='2026_12_11_040000_create_user_resource_favorites';
    public const TABLE='user_resource_favorites';

    public static function available(Connection $db): bool
    {
        $table=$db->getSchemaBuilder()->hasTable(self::TABLE);
        $recorded=$db->table('migrations')->where('migration',self::MIGRATION)->count();
        if ($recorded!==($table?1:0)) {
            throw new RuntimeException('Resource favorites migration and table disagree. Keep the data quarantined.');
        }
        if ($table && $db->table('information_schema.TABLES')->where('TABLE_SCHEMA',$db->getDatabaseName())
            ->where('TABLE_NAME',self::TABLE)->value('ENGINE')!=='InnoDB') {
            throw new RuntimeException('Resource favorites require transactional storage.');
        }
        return $table;
    }
}
