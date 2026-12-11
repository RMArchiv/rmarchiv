<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ArchiveDownload;
use App\Services\HistoricalMediaBindings;
use App\Services\ResourceCollectionSchema;
use App\Services\ResourceCollections;
use App\Services\ResourceFavoriteSchema;
use App\Services\ResourceFavorites;
use App\Services\ResourceMetadataProjection;
use App\Services\ResourceRasterPreview;
use App\Support\InternalQaCommandEnvironment;
use App\Support\ResourceFavoriteVisibility;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Bounded, aggregate-only inventory. Never grants rights or enables a feature. */
final class AuditResourceLibraryReadiness extends Command
{
    protected $signature='qa:resource-library-readiness {--check-local-files : Check canonical local file metadata without opening content}';
    protected $description='Read-only resource library inventory, no activation or rights approval';
    private const MAX_ROWS=100000;

    private function allowed(): bool
    {
        if ($this->option('env')!==null || InternalQaCommandEnvironment::refusal()!==null
            || app()->environment('production') || config('app.debug')!==false
            || config('database.default')!=='mysql') return false;
        if (app()->environment('testing')) {
            if (!HistoricalMediaBindings::isolatedTest()) return false;
            foreach (['mysql','tracker','testing'] as $name) {
                $connection=config('database.connections.'.$name);
                if (($connection['database']??null)!=='rmarchiv_test'
                    || ($connection['username']??null)!=='rmarchiv_test'
                    || !in_array($connection['host']??null,['127.0.0.1','rmarchiv-test-db'],true)) return false;
            }
            return true;
        }
        return app()->environment('dev','development','local') && config('app.url')==='https://dev.rmarchiv.de';
    }

    private function localAvailability(?string $relative): string
    {
        try {
            $path=app(ArchiveDownload::class)->path($relative,'resources');
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode()!==404) throw $error;
            return 'unresolved';
        }
        clearstatcache(true,$path);
        $size=@filesize($path);
        if (!is_int($size) || !is_readable($path)) return 'unreadable';
        return $size>0?'readable_nonempty':'empty';
    }

    public function handle(): int
    {
        try {
            if (!$this->allowed()) throw new RuntimeException('Unsupported context.');
            $db=DB::connection();
            $favorites=ResourceFavoriteSchema::available($db);
            $collections=ResourceCollectionSchema::available($db);
            // Do not fetch personal rows or names, even on a migrated database.
            $report=[
                'release_authorized'=>false,
                'rights_review_required'=>true,
                'activation_scope'=>[
                    'qa_only'=>config('resource_library.qa_only')===true,
                    'allowlisted_accounts'=>count(config('resource_library.qa_user_ids',[])),
                ],
                'favorites'=>[
                    'schema'=>$favorites?'available':'pending',
                    'flag_requested'=>config('resource_library.enabled')===true,
                    'effective'=>app(ResourceFavorites::class)->enabled(),
                    'empty'=>$favorites?!$db->table(ResourceFavoriteSchema::TABLE)->exists():null,
                ],
                'collections'=>[
                    'schema'=>$collections?'available':'pending',
                    'flag_requested'=>config('resource_library.collections_enabled')===true,
                    'effective'=>app(ResourceCollections::class)->enabled(),
                    'empty'=>$collections?!$db->table(ResourceCollectionSchema::COLLECTIONS)->exists()
                        && !$db->table(ResourceCollectionSchema::ITEMS)->exists():null,
                ],
                'structured_metadata_projection_enabled'=>ResourceMetadataProjection::enabled(),
            ];
            $counts=['total'=>0,'linkable'=>0,'unaddressable'=>0,'external_http'=>0,
                'external_invalid'=>0,'local_canonical_path'=>0,'local_invalid_path'=>0,
                'unknown_content_type'=>0];
            $checkFiles=(bool)$this->option('check-local-files');
            $files=['readable_nonempty'=>0,'empty'=>0,'unresolved'=>0,'unreadable'=>0];
            foreach ($db->table('resources')->select('id','type','cat','content_type','content_path')
                ->lazyById(250) as $row) {
                if (++$counts['total']>self::MAX_ROWS) throw new RuntimeException('Inventory budget exceeded.');
                $counts[ResourceFavoriteVisibility::linkable($row)?'linkable':'unaddressable']++;
                if ($row->content_type==='url') {
                    $valid=is_string($row->content_path) && filter_var($row->content_path,FILTER_VALIDATE_URL)
                        && in_array(strtolower(parse_url($row->content_path,PHP_URL_SCHEME)??''),['http','https'],true);
                    $counts[$valid?'external_http':'external_invalid']++;
                } elseif (in_array($row->content_type,['image','imagefile','audio','video','archive'],true)) {
                    $canonical=ResourceRasterPreview::filename($row->content_path)!==null;
                    $counts[$canonical?'local_canonical_path':'local_invalid_path']++;
                    if ($checkFiles && $canonical) $files[$this->localAvailability($row->content_path)]++;
                } else {
                    $counts['unknown_content_type']++;
                }
            }
            $report['catalog']=$counts;
            if ($checkFiles) {
                $report['local_file_metadata']=$files;
                $report['local_file_metadata']['checked']=array_sum($files);
            }
            // File metadata is not content integrity, a preview, or a rights audit.
            $report['file_bytes_checked']=false;
            $this->line(json_encode($report,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Resource library inventory refused or failed. No activation authorized.');
            return self::FAILURE;
        }
    }
}
