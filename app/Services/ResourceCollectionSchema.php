<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

final class ResourceCollectionSchema
{
    public const MIGRATION='2026_12_11_050000_create_user_resource_collections';
    public const COLLECTIONS='user_resource_collections';
    public const ITEMS='user_resource_collection_items';

    public static function available(Connection $db): bool
    {
        $schema=$db->getSchemaBuilder();
        $collections=$schema->hasTable(self::COLLECTIONS);
        $items=$schema->hasTable(self::ITEMS);
        $recorded=$db->table('migrations')->where('migration',self::MIGRATION)->count();
        if ($collections!==$items || $recorded!==($collections?1:0)) {
            throw new RuntimeException('Resource collection migration and tables disagree.');
        }
        if ($collections) {
            $engines=$db->table('information_schema.TABLES')->where('TABLE_SCHEMA',$db->getDatabaseName())
                ->whereIn('TABLE_NAME',[self::COLLECTIONS,self::ITEMS])->pluck('ENGINE','TABLE_NAME');
            foreach ([self::COLLECTIONS,self::ITEMS] as $table) {
                if ($engines->get($table)!=='InnoDB') throw new RuntimeException('Resource collections require transactional storage.');
            }
        }
        return $collections;
    }
}
