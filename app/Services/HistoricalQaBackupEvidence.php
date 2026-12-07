<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use DateTimeImmutable;
use DomainException;
use stdClass;

/** Offline verification only: a matching receipt is not transfer authorization. */
final class HistoricalQaBackupEvidence
{
    private const TABLES = ['migrations','games','developer','games_files','screenshots',
        'internal_qa_audit','internal_qa_developer_audit','qa_duplicate_fixture_events'];
    private const MEDIA = ['file:5116','file:5117','file:5118','file:5119','file:5120','screenshot:18673','screenshot:18674'];

    public function verify(string $directory, string $source, string $database, int $owner,
        string $revision, string $pin, ?Closure $clock = null): array
    {
        return $this->verifyProof($directory,$source,$database,$owner,$revision,$pin,$clock)['summary'];
    }

    /** Internal proof for the gated transfer, never printed by the verifier command. */
    public function verifyProof(string $directory, string $source, string $database, int $owner,
        string $revision, string $pin, ?Closure $clock = null): array
    {
        $clock ??= static fn (): int => time();
        $now = $clock();
        self::require(self::sha($source) && self::identifier($database) && $owner > 0
            && preg_match('/\A[a-f0-9]{40}\z/', $revision) && self::sha($pin), 'Independent expected identity required.');
        $evidence = new HistoricalQaPrivateEvidence($directory);
        [$receipt, $actualPin] = $evidence->json('receipt.json');
        self::require(hash_equals($pin, $actualPin), 'Receipt hash differs.');
        self::keys($receipt, ['version','scope','revision','source_sha256','restore_sha256','dump_sha256',
            'dump_bytes','restore_input_sha256','dump_exit','restore_exit','writers_quiesced','restore_isolated',
            'source_identity_verified','restore_identity_verified','dump_completed_at','restore_completed_at',
            'created_at','expected_tables','sql_objects']);
        self::require($receipt->version === 1 && $receipt->scope === 'historical-qa-dev'
            && $receipt->revision === $revision && $receipt->dump_exit === 0 && $receipt->restore_exit === 0
            && $receipt->writers_quiesced === true && $receipt->restore_isolated === true
            && $receipt->source_identity_verified === true && $receipt->restore_identity_verified === true
            && is_int($receipt->dump_bytes) && $receipt->dump_bytes > 0 && self::sha($receipt->dump_sha256)
            && $receipt->restore_input_sha256 === $receipt->dump_sha256, 'Incomplete backup/restore attestation.');
        [$before, $sourceHash] = $evidence->json('source.json');
        [$restore, $restoreHash] = $evidence->json('restore.json');
        [$current] = $evidence->json('current.json');
        self::require($receipt->source_sha256 === $sourceHash && $receipt->restore_sha256 === $restoreHash,
            'Source or restored inventory hash differs.');
        self::require(is_array($receipt->expected_tables), 'Missing privileged table inventory.');
        foreach ($receipt->expected_tables as $name) {
            self::require(self::identifier($name), 'Invalid privileged table name.');
        }
        $names = array_values(array_unique($receipt->expected_tables));
        sort($names, SORT_STRING);
        self::require($names === $receipt->expected_tables
            && self::same($receipt->sql_objects, (object)['views'=>0,'routines'=>0,'triggers'=>0,'events'=>0]),
            'Unsupported or incomplete privileged SQL object inventory.');
        $sourceTime = self::inventory($before, $database, $owner);
        $restoreTime = self::inventory($restore, $database, $owner);
        $currentTime = self::inventory($current, $database, $owner);
        $tables = array_keys(get_object_vars($before->tables));
        sort($tables, SORT_STRING);
        self::require($tables === $names, 'Application tables differ from privileged inventory.');
        self::require($before->server_fingerprint === $source && $current->server_fingerprint === $source
            && $restore->server_fingerprint !== $source, 'Restore must be a different instance and current identity must match.');
        self::require($before->server_version === $restore->server_version
            && $before->server_version === $current->server_version, 'MariaDB version differs.');
        foreach ([$restore, $current] as $candidate) {
            foreach (['preview','tables','media'] as $key) {
                self::require(self::same($before->$key, $candidate->$key), 'Historical '.$key.' inventory differs.');
            }
        }
        $times = [$sourceTime, self::timestamp($receipt->dump_completed_at),
            self::timestamp($receipt->restore_completed_at), $restoreTime,
            self::timestamp($receipt->created_at), $currentTime, $now];
        $sorted = $times;
        sort($sorted, SORT_NUMERIC);
        self::require($times === $sorted, 'Backup evidence timestamps are inconsistent.');
        self::fresh($now, $sourceTime, $currentTime);
        [$hash, $bytes] = $evidence->dump();
        self::require($hash === $receipt->dump_sha256 && $bytes === $receipt->dump_bytes, 'SQL artifact size or SHA-256 differs.');
        $evidence->unchanged();
        self::fresh($clock(), $sourceTime, $currentTime);
        return ['summary'=>['result'=>'backup-evidence-matches', 'tables'=>count($tables),
            'preview_digest'=>$before->preview->digest, 'transfer_authorized'=>false],
            'current'=>$current,'expires_at'=>min($sourceTime+3600,$currentTime+300)];
    }

    private static function inventory(stdClass $data, string $database, int $owner): int
    {
        self::keys($data, ['version','mode','captured_at','database','server_fingerprint','server_version','owner','preview','tables','media']);
        self::require($data->version === 1 && $data->mode === 'historical-backup-inventory'
            && $data->database === $database && $data->owner === $owner && self::sha($data->server_fingerprint)
            && is_string($data->server_version) && stripos($data->server_version, 'mariadb') !== false, 'Inventory identity differs.');
        $p = $data->preview;
        self::keys($p, ['digest','preserved_digest','changes','counts']);
        self::require(self::sha($p->digest) && self::sha($p->preserved_digest)
            && self::same($p->changes, (object)['games'=>2,'developers'=>2])
            && $p->counts instanceof stdClass && ($p->counts->games ?? null) === 2
            && ($p->counts->developers ?? null) === 2, 'Preview is not the unclassified baseline.');
        foreach ($p->counts as $n) self::require(is_int($n) && $n >= 0, 'Invalid preview count.');
        self::require($data->tables instanceof stdClass, 'Missing application tables.');
        foreach (self::TABLES as $name) self::require(property_exists($data->tables,$name), 'Required application table missing.');
        foreach ($data->tables as $name=>$entry) {
            self::keys($entry, ['schema_sha256','checksum','rows']);
            self::require(self::identifier($name) && self::sha($entry->schema_sha256)
                && is_string($entry->checksum) && preg_match('/\A[0-9]{1,20}\z/', $entry->checksum)
                && is_int($entry->rows) && $entry->rows >= 0, 'Invalid table evidence.');
        }
        self::keys($data->media, self::MEDIA);
        self::require($data->media->{'file:5119'} === null, 'Previously missing original changed.');
        foreach ($data->media as $key=>$entry) {
            if ($key === 'file:5119') continue;
            self::keys($entry, ['bytes','sha256']);
            self::require(is_int($entry->bytes) && $entry->bytes > 0 && $entry->bytes <= 2147483648
                && self::sha($entry->sha256), 'Invalid original evidence.');
        }
        return self::timestamp($data->captured_at);
    }

    private static function timestamp(mixed $value): int
    {
        self::require(is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $value), 'Invalid UTC timestamp.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
        self::require($date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value && substr($value,0,4)!=='0000', 'Invalid UTC timestamp.');
        return $date->getTimestamp();
    }

    private static function fresh(int $now, int $source, int $current): void
    {
        self::require($now >= $current && $now - $source <= 3600 && $now - $current <= 300,
            'Backup or current source evidence is stale.');
    }

    private static function keys(mixed $value, array $expected): void
    {
        self::require($value instanceof stdClass, 'Expected JSON object.');
        $actual = array_keys(get_object_vars($value));
        sort($actual, SORT_STRING);
        sort($expected, SORT_STRING);
        self::require($actual === $expected, 'Unknown or incomplete evidence fields.');
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }

    private static function identifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $value) === 1;
    }

    /** Compare JSON objects independent of key ordering, preserving scalar types. */
    public static function same(mixed $a, mixed $b): bool
    {
        if ($a instanceof stdClass && $b instanceof stdClass) {
            $aa = get_object_vars($a);
            $bb = get_object_vars($b);
            if (count($aa) !== count($bb)) return false;
            foreach ($aa as $key=>$value) {
                if (!array_key_exists($key,$bb) || !self::same($value,$bb[$key])) return false;
            }
            return true;
        }
        return $a === $b;
    }

    public static function require(bool $condition, string $message): void
    {
        if (!$condition) throw new DomainException($message);
    }
}
