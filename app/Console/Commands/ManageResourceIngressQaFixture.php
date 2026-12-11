<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\HistoricalMediaBindings;
use App\Services\PlaytimeGeneration;
use App\Services\ResourceCollectionSchema;
use App\Services\ResourceCollections;
use App\Services\ResourceFavoriteSchema;
use App\Services\ResourceFavorites;
use App\Services\ResourceIngressQaFixtures;
use App\Services\ResourceLibraryQaAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Exact fixture lifecycle restricted to the named isolated QA clone. */
final class ManageResourceIngressQaFixture extends Command
{
    protected $signature='qa:resource-ingress-fixture {operation : setup, verify, or cleanup}';
    protected $description='Create, verify or remove exact private resource ingress QA fixtures';

    private const APP_HOSTNAME='rmarchiv-qa-resource-app';
    private const DB_HOSTNAME='45ff1ebff163';

    private function guard(): User
    {
        if (!app()->runningInConsole() || !app()->environment('testing')
            || getenv('APP_ENV')!=='testing' || getenv('GITHUB_ACTIONS')!=='true'
            || getenv('RMARCHIV_TEST_ISOLATED')!=='1' || getenv('RMARCHIV_QA_CLONE')!=='1'
            || getenv('RMARCHIV_QA_RESOURCE_INGRESS')!=='1'
            || gethostname()!==self::APP_HOSTNAME
            || config('app.debug')!==false || config('app.url')!=='http://rmarchiv-test-app:8000'
            || config('database.default')!=='mysql'
            || config('database.connections.mysql.host')!=='rmarchiv-test-db'
            || config('database.connections.mysql.database')!=='rmarchiv_test'
            || config('database.connections.mysql.username')!=='rmarchiv_test'
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
            || !HistoricalMediaBindings::isolatedTest()
            || config('resource_library.qa_only')!==true) {
            throw new RuntimeException('Unsupported ingress QA fixture environment.');
        }
        $db=DB::connection('mysql');
        $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
        if ($db->getDatabaseName()!=='rmarchiv_test' || $server->db_name!=='rmarchiv_test'
            || $server->hostname!==self::DB_HOSTNAME || !str_contains(strtolower($server->version),'mariadb')) {
            throw new RuntimeException('Ingress QA clone database identity mismatch.');
        }
        if (!ResourceFavoriteSchema::available($db) || !ResourceCollectionSchema::available($db)) {
            throw new RuntimeException('Private resource schemas are not ready in the QA clone.');
        }
        $owner=User::query()->where('name','RMArchiv-QA')->first();
        if (!$owner || $owner->isBanned() || User::query()->where('name','RMArchiv-QA')->count()!==1
            || !app(ResourceLibraryQaAccess::class)->allows($owner)
            || !app(ResourceFavorites::class)->enabledFor($owner)
            || !app(ResourceCollections::class)->enabledFor($owner)) {
            throw new RuntimeException('The exact allowlisted QA owner is unavailable.');
        }
        return $owner;
    }

    public function handle(ResourceIngressQaFixtures $fixtures): int
    {
        try {
            $owner=$this->guard();
            $operation=(string)$this->argument('operation');
            if ($operation==='setup') {
                if (DB::table(ResourceFavoriteSchema::TABLE)->count()!==0
                    || DB::table(ResourceCollectionSchema::COLLECTIONS)->count()!==0
                    || DB::table(ResourceCollectionSchema::ITEMS)->count()!==0) {
                    throw new RuntimeException('QA clone private resource schemas are not empty.');
                }
                $result=$fixtures->create($owner,app(PlaytimeGeneration::class)->current($owner));
            } elseif ($operation==='verify') {
                $result=$fixtures->verify();
            } elseif ($operation==='cleanup') {
                $result=$fixtures->cleanup();
                if (DB::table(ResourceFavoriteSchema::TABLE)->count()!==0
                    || DB::table(ResourceCollectionSchema::COLLECTIONS)->count()!==0
                    || DB::table(ResourceCollectionSchema::ITEMS)->count()!==0) {
                    throw new RuntimeException('QA clone private resource schemas are not empty after cleanup.');
                }
            } else {
                throw new RuntimeException('Unknown ingress fixture operation.');
            }
            $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Resource ingress QA fixture refused or failed. No IDs, paths or private values emitted.');
            return self::FAILURE;
        }
    }
}
