<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Reversible, synthetic-only fixture for the isolated private resource ingress. */
final class ResourceIngressQaFixtures
{
    private const MARKER = 'RMArchiv QA Resource Ingress 845';

    private function guard(): void
    {
        if (!HistoricalMediaBindings::isolatedTest()
            || DB::connection()->getDatabaseName() !== 'rmarchiv_test'
            || DB::connection()->getConfig('username') !== 'rmarchiv_test') {
            throw new RuntimeException('Isolated fixture environment required.');
        }
    }

    private function receiptPath(): string
    {
        return storage_path('app/private/qa-resource-ingress/current.json');
    }

    private function names(string $nonce): array
    {
        if (!preg_match('/\A[a-f0-9]{16}\z/D', $nonce)) {
            throw new RuntimeException('Invalid fixture nonce.');
        }
        return [
            'filename' => 'qa-ingress-'.$nonce.'.txt',
            'initial_title' => self::MARKER.' '.$nonce,
            'renamed_title' => self::MARKER.' Renamed '.$nonce,
            'foreign_title' => self::MARKER.' Foreign '.$nonce,
            'foreign_name' => 'qa-ingress-'.$nonce,
            'foreign_email' => 'qa-ingress-'.$nonce.'@example.invalid',
            'resource_title' => self::MARKER.' Download '.$nonce,
        ];
    }

    private function bytes(string $nonce): string
    {
        return self::MARKER.' synthetic download '.$nonce."\n";
    }

    private function mediaPath(string $filename): string
    {
        $disk = Storage::disk('local');
        $directory = $disk->path('resources');
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Fixture media directory unavailable.');
        }
        if (is_link($directory) || realpath($directory) !== realpath($disk->path('')).'/resources') {
            throw new RuntimeException('Noncanonical fixture media directory.');
        }
        return $directory.'/'.$filename;
    }

    private function createFile(string $path, string $bytes): void
    {
        $old = umask(0077);
        try {
            $handle = @fopen($path, 'xb');
            if (!$handle) throw new RuntimeException('Fixture file already exists or is inaccessible.');
            try {
                if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle) || !fsync($handle)) {
                    throw new RuntimeException('Fixture file write failed.');
                }
            } catch (Throwable $error) {
                fclose($handle);
                @unlink($path);
                throw $error;
            }
            fclose($handle);
        } finally {
            umask($old);
        }
    }

    private function safeRead(string $path, int $limit): string
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!$stat || ($stat['mode'] & 0170777) !== 0100600 || $stat['nlink'] !== 1
            || $stat['size'] < 1 || $stat['size'] > $limit || realpath($path) !== $path) {
            throw new RuntimeException('Unsafe fixture file.');
        }
        $handle = @fopen($path, 'rb');
        if (!$handle) throw new RuntimeException('Fixture file unavailable.');
        try {
            $opened = fstat($handle);
            $bytes = stream_get_contents($handle, $limit + 1);
            $after = fstat($handle);
            clearstatcache(true, $path);
            $current = @lstat($path);
            foreach ([$opened, $after, $current] as $entry) {
                if (!$entry || $entry['dev'] !== $stat['dev'] || $entry['ino'] !== $stat['ino']
                    || $entry['size'] !== $stat['size'] || $entry['nlink'] !== 1
                    || $entry['mode'] !== $stat['mode']) {
                    throw new RuntimeException('Fixture file changed while reading.');
                }
            }
            if (!is_string($bytes) || strlen($bytes) !== $stat['size']) {
                throw new RuntimeException('Fixture file read incomplete.');
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    private function read(): array
    {
        $receipt = json_decode($this->safeRead($this->receiptPath(), 8192), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($receipt) || ($receipt['version'] ?? null) !== 1
            || ($receipt['marker'] ?? null) !== self::MARKER || !is_string($receipt['nonce'] ?? null)) {
            throw new RuntimeException('Invalid fixture receipt.');
        }
        foreach (['owner_id', 'foreign_owner_id', 'collection_id', 'foreign_collection_id', 'resource_id'] as $key) {
            if (!is_int($receipt[$key] ?? null) || $receipt[$key] < 1) {
                throw new RuntimeException('Invalid fixture identity.');
            }
        }
        if ($receipt['owner_id'] === $receipt['foreign_owner_id']
            || $receipt['collection_id'] === $receipt['foreign_collection_id']
            || !is_int($receipt['generation'] ?? null) || $receipt['generation'] < 0
            || ($receipt['resource_type'] ?? null) !== 'tools'
            || ($receipt['resource_category'] ?? null) !== 'fixture'
            || ($receipt['content_type'] ?? null) !== 'archive') {
            throw new RuntimeException('Invalid fixture scope.');
        }
        foreach ($this->names($receipt['nonce']) as $key => $value) {
            if (($receipt[$key] ?? null) !== $value) throw new RuntimeException('Invalid fixture marker.');
        }
        return $receipt;
    }

    public function create(User $owner, int $generation): array
    {
        $this->guard();
        $path = $this->receiptPath();
        $directory = dirname($path);
        if (file_exists($path) || is_link($path) || is_dir($directory)
            || DB::table('resources')->where('title', 'like', self::MARKER.'%')->exists()
            || DB::table('users')->where('name', 'like', 'qa-ingress-%')->exists()) {
            throw new RuntimeException('Prior ingress fixture exists.');
        }
        if (!mkdir($directory, 0700, true) || realpath($directory) !== $directory) {
            throw new RuntimeException('Unsafe receipt directory.');
        }
        $nonce = bin2hex(random_bytes(8));
        $names = $this->names($nonce);
        $media = $this->mediaPath($names['filename']);
        $mediaCreated = false;
        $receiptCreated = false;
        try {
            $this->createFile($media, $this->bytes($nonce));
            $mediaCreated = true;
            DB::transaction(function () use ($owner, $generation, $nonce, $names, $path, &$receiptCreated): void {
                $now = now();
                $foreign = (int) DB::table('users')->insertGetId([
                    'name' => $names['foreign_name'], 'email' => $names['foreign_email'],
                    'password' => Hash::make(bin2hex(random_bytes(32))),
                    'is_admin' => 0, 'banned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $resource = (int) DB::table('resources')->insertGetId([
                    'type' => 'tools', 'cat' => 'fixture', 'user_id' => $owner->id,
                    'title' => $names['resource_title'], 'desc_md' => '', 'desc_html' => '',
                    'content_type' => 'archive', 'content_path' => 'resources/'.$names['filename'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $collection = app(ResourceCollections::class)->create($owner, $names['initial_title'], $generation);
                $foreignCollection = (int) DB::table(ResourceCollectionSchema::COLLECTIONS)->insertGetId([
                    'user_id' => $foreign, 'title' => $names['foreign_title'], 'revision' => 0,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $receipt = [
                    'version' => 1, 'marker' => self::MARKER, 'nonce' => $nonce,
                    'owner_id' => (int) $owner->id, 'foreign_owner_id' => $foreign,
                    'collection_id' => $collection, 'foreign_collection_id' => $foreignCollection,
                    'resource_id' => $resource, 'resource_type' => 'tools', 'resource_category' => 'fixture',
                    'content_type' => 'archive', 'generation' => $generation,
                ] + $names;
                $this->createFile($path, json_encode($receipt, JSON_THROW_ON_ERROR));
                $receiptCreated = true;
            });
        } catch (Throwable $error) {
            if ($receiptCreated) @unlink($path);
            if ($mediaCreated) @unlink($media);
            @rmdir($directory);
            throw $error;
        }
        return ['status' => 'created', 'collections' => 2, 'items' => 0, 'favorites' => 0, 'synthetic_resources' => 1];
    }

    private function verifyIdentity(array $r): void
    {
        if (!DB::table('users')->where('id', $r['foreign_owner_id'])->where('name', $r['foreign_name'])
                ->where('email', $r['foreign_email'])->whereNotNull('banned_at')->exists()
            || !DB::table('resources')->where('id', $r['resource_id'])->where('user_id', $r['owner_id'])
                ->where('title', $r['resource_title'])->where('content_path', 'resources/'.$r['filename'])
                ->where('type', 'tools')->where('cat', 'fixture')->where('content_type', 'archive')->exists()
            || !hash_equals($this->bytes($r['nonce']), $this->safeRead($this->mediaPath($r['filename']), 1024))) {
            throw new RuntimeException('Synthetic identity changed.');
        }
    }

    public function verify(): array
    {
        $this->guard();
        $r = $this->read();
        $this->verifyIdentity($r);
        $own = DB::table(ResourceCollectionSchema::COLLECTIONS)->where('id', $r['collection_id'])
            ->where('user_id', $r['owner_id'])->where('title', $r['renamed_title'])->where('revision', 3)->exists();
        $foreign = DB::table(ResourceCollectionSchema::COLLECTIONS)->where('id', $r['foreign_collection_id'])
            ->where('user_id', $r['foreign_owner_id'])->where('title', $r['foreign_title'])->where('revision', 0)->exists();
        if (!$own || !$foreign
            || DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id', $r['collection_id'])->exists()
            || !DB::table(ResourceFavoriteSchema::TABLE)->where('user_id', $r['owner_id'])
                ->where('resource_id', $r['resource_id'])->exists()) {
            throw new RuntimeException('Ingress fixture state mismatch.');
        }
        return ['status' => 'verified', 'collections' => 2, 'items' => 0, 'favorites' => 1];
    }

    public function cleanup(): array
    {
        $this->guard();
        $r = $this->read();
        $this->verifyIdentity($r);
        DB::transaction(function () use ($r): void {
            $collections = DB::table(ResourceCollectionSchema::COLLECTIONS);
            if (!(clone $collections)->where('id', $r['collection_id'])->where('user_id', $r['owner_id'])
                    ->whereIn('title', [$r['initial_title'], $r['renamed_title']])->exists()
                || !(clone $collections)->where('id', $r['foreign_collection_id'])->where('user_id', $r['foreign_owner_id'])
                    ->where('title', $r['foreign_title'])->exists()
                || DB::table(ResourceCollectionSchema::ITEMS)->whereIn('collection_id', [$r['collection_id'], $r['foreign_collection_id']])
                    ->where(fn ($q) => $q->where('collection_id', '!=', $r['collection_id'])->orWhere('resource_id', '!=', $r['resource_id']))->exists()
                || DB::table(ResourceCollectionSchema::ITEMS)->where('resource_id', $r['resource_id'])->where('collection_id', '!=', $r['collection_id'])->exists()
                || DB::table(ResourceFavoriteSchema::TABLE)->where('resource_id', $r['resource_id'])->where('user_id', '!=', $r['owner_id'])->exists()) {
                throw new RuntimeException('Unexpected fixture relationships.');
            }
            foreach (['comments', 'tag_relations', 'user_reports'] as $table) {
                if (DB::table($table)->where('content_type', 'resource')->where('content_id', $r['resource_id'])->exists()) {
                    throw new RuntimeException('Fixture acquired an external reference.');
                }
            }
            if (DB::getSchemaBuilder()->hasTable('resource_metadata_claims')
                && DB::table('resource_metadata_claims')->where('resource_id', $r['resource_id'])->exists()) {
                throw new RuntimeException('Fixture acquired metadata claims.');
            }
            DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id', $r['collection_id'])->where('resource_id', $r['resource_id'])->delete();
            DB::table(ResourceFavoriteSchema::TABLE)->where('user_id', $r['owner_id'])->where('resource_id', $r['resource_id'])->delete();
            (clone $collections)->where('id', $r['collection_id'])->where('user_id', $r['owner_id'])->delete();
            (clone $collections)->where('id', $r['foreign_collection_id'])->where('user_id', $r['foreign_owner_id'])->delete();
            DB::table('resources')->where('id', $r['resource_id'])->where('title', $r['resource_title'])->delete();
            DB::table('users')->where('id', $r['foreign_owner_id'])->where('name', $r['foreign_name'])
                ->where('email', $r['foreign_email'])->delete();
        });
        if (DB::table('resources')->where('id', $r['resource_id'])->exists()
            || DB::table('users')->where('id', $r['foreign_owner_id'])->exists()
            || DB::table(ResourceCollectionSchema::COLLECTIONS)->whereIn('id', [$r['collection_id'], $r['foreign_collection_id']])->exists()
            || DB::table(ResourceFavoriteSchema::TABLE)->where('resource_id', $r['resource_id'])->exists()
            || DB::table(ResourceCollectionSchema::ITEMS)->where('resource_id', $r['resource_id'])->exists()) {
            throw new RuntimeException('Fixture cleanup incomplete.');
        }
        if (!unlink($this->mediaPath($r['filename'])) || !unlink($this->receiptPath())) {
            throw new RuntimeException('Fixture file cleanup incomplete.');
        }
        rmdir(dirname($this->receiptPath()));
        return ['status' => 'cleaned', 'collections' => 0, 'items' => 0, 'favorites' => 0, 'receipt_present' => false];
    }
}
