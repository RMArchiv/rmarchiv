<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Bounded guest policy verification and optional credential-free DEV HEAD checks. */
final class HistoricalMediaGuestCheck
{
    public function check(HistoricalMediaBindings $registry, bool $http = true): array
    {
        $bindings=$registry->read();
        $root=rtrim(Storage::disk('local')->path('attachments'),DIRECTORY_SEPARATOR);
        if (count($bindings)>100 || !is_dir($root) || realpath($root)!==$root) {
            throw new RuntimeException('Historical media guest verification unavailable.');
        }
        $summary=['registered'=>count($bindings),'matched'=>0,'denied'=>0,'now_public'=>0,'failed'=>0,'complete'=>false];
        $entries=0;
        $deadline=hrtime(true)+60_000_000_000;
        foreach ($bindings as $key=>$binding) {
            if ($binding['kind']!=='message_copy') continue;
            $summary['matched']++;
            if (app(HistoricalMessageCopy::class)->forViewer($key,null,$registry)!==null) {
                $summary['failed']++;
                continue;
            }
            if (!$http || $this->deniedHttp(HistoricalMessageCopy::PREFIX.$key)) {
                $summary['denied']++;
            } else {
                $summary['failed']++;
            }
        }
        foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$entries>200000 || hrtime(true)>$deadline) return $summary;
            $name=$entry->getFilename();
            if (!isset($bindings[hash('sha256',$name)]) || $bindings[hash('sha256',$name)]['kind']==='message_copy') continue;
            $summary['matched']++;
            if ($registry->readable($name,null)) {
                // Publication of an original news parent is intentionally dynamic.
                $summary['now_public']++;
                continue;
            }
            if (!$http) {
                $summary['denied']++;
                continue;
            }
            if ($this->deniedHttp('/storage/attachments/'.rawurlencode($name))) {
                $summary['denied']++;
            } else {
                $summary['failed']++;
            }
        }
        $summary['complete']=hrtime(true)<=$deadline && $summary['matched']===$summary['registered']
            && $summary['failed']===0 && $summary['denied']+$summary['now_public']===$summary['registered'];
        return $summary;
    }

    private function deniedHttp(string $path): bool
    {
        $response=Http::withoutRedirecting()->connectTimeout(2)->timeout(4)
            ->withOptions(['proxy'=>'','verify'=>true])->head('https://dev.rmarchiv.de'.$path);
        $cache=strtolower($response->header('Cache-Control')??'');
        return $response->status()===404 && str_contains($cache,'private')
            && str_contains($cache,'no-store') && !$response->header('ETag')
            && !$response->header('Last-Modified');
    }
}
