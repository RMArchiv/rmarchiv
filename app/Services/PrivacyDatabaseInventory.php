<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/**
 * Read-only full database inventory for externally fenced backup/restore
 * rehearsals. The digest is a comparison receipt, not a backup or proof of
 * writer fencing. No row contents, table definitions or checksums are emitted.
 */
final class PrivacyDatabaseInventory
{
    private const REQUIRED = [
        'migrations', 'users', 'user_game_states', 'user_lists', 'user_list_items',
        'revisions', 'content_attachments', 'games_savegames', 'play_sessions',
        'play_session_credits', 'user_manual_playtimes', 'playtime_generations',
        'playtime_community_consents',
    ];

    public function capture(Connection $db, string $expectedTableList): array
    {
        if ($db->getDriverName() !== 'mysql' || $db->transactionLevel() !== 1
            || !preg_match('/\A[a-f0-9]{64}\z/', $expectedTableList)) {
            throw new RuntimeException('An independently pinned table inventory and read-only transaction are required.');
        }

        $database = $db->getDatabaseName();
        $objects = $db->select('SELECT TABLE_NAME AS table_name, TABLE_TYPE AS table_type, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME', [$database]);
        $tables = [];
        foreach ($objects as $object) {
            $name = $object->table_name;
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $name)
                || $object->table_type !== 'BASE TABLE'
                || !in_array($object->engine, ['InnoDB', 'MyISAM'], true)) {
                throw new RuntimeException('Unsupported database object or storage engine.');
            }
            $tables[$name] = $object->engine;
        }
        ksort($tables, SORT_STRING);
        $names = array_keys($tables);
        if (array_diff(self::REQUIRED, $names) !== []
            || !hash_equals($expectedTableList, hash('sha256', implode("\n", $names)."\n"))) {
            throw new RuntimeException('Database table inventory differs from the independent pin.');
        }
        ResourceFavoriteSchema::available($db);
        ResourceCollectionSchema::available($db);
        foreach (['ROUTINES'=>'ROUTINE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table => $column) {
            if ((int) $db->selectOne("SELECT COUNT(*) AS n FROM information_schema.$table WHERE $column=?", [$database])->n !== 0) {
                throw new RuntimeException('Additional SQL objects require a separately reviewed backup contract.');
            }
        }

        $evidence = [];
        foreach ($tables as $name => $engine) {
            $identifier = '`'.$name.'`';
            $definition = (array) $db->selectOne('SHOW CREATE TABLE '.$identifier);
            $sql = $definition['Create Table'] ?? null;
            $checksum = (array) $db->selectOne('CHECKSUM TABLE '.$identifier.' EXTENDED');
            $value = (string) ($checksum['Checksum'] ?? '');
            if (!is_string($sql) || $sql === '' || !preg_match('/\A[0-9]{1,20}\z/', $value)) {
                throw new RuntimeException('Complete table evidence unavailable.');
            }
            $evidence[$name] = [
                'engine' => $engine,
                'schema_sha256' => hash('sha256', $sql),
                'mariadb_checksum' => $value,
                'rows' => (int) $db->selectOne('SELECT COUNT(*) AS n FROM '.$identifier)->n,
            ];
        }
        $version = (string) $db->selectOne('SELECT VERSION() AS version')->version;
        if (stripos($version, 'mariadb') === false) {
            throw new RuntimeException('MariaDB version required.');
        }
        return [
            'tables' => count($tables),
            'table_list_sha256' => $expectedTableList,
            'inventory_sha256' => hash('sha256', json_encode([
                'version' => 1, 'server_version' => $version, 'tables' => $evidence,
            ], JSON_THROW_ON_ERROR)),
            'promotion_authorized' => false,
        ];
    }

    public function verify(Connection $db, string $expectedTableList, string $expectedInventory): array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $expectedInventory)) {
            throw new RuntimeException('Independent source inventory pin required.');
        }
        $receipt = $this->capture($db, $expectedTableList);
        if (!hash_equals($expectedInventory, $receipt['inventory_sha256'])) {
            throw new RuntimeException('Restored database inventory differs from source. Keep quarantined.');
        }
        return $receipt;
    }
}
