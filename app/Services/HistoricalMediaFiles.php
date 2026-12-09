<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Metadata-only reconciliation of flat historical attachment names.
 * Never opens, hashes, follows links to, modifies or exports any media bytes.
 */
final class HistoricalMediaFiles
{
    private const MAX_ENTRIES = 200000;
    private const STATES = ['regular','hardlinked','unreadable','unsafe','missing'];

    public static function emptyCounts(): array
    {
        return array_fill_keys(self::STATES,0);
    }

    /**
     * @param array<string,array{class:string,shape:string}> $classes candidate metadata (never emitted)
     * @return array aggregate counts only, or an explicitly incomplete result
     */
    public function reconcile(array $classes, int $deadline): array
    {
        $incomplete = ['complete'=>false,'reason'=>'storage-unavailable'];
        $disk = Storage::disk('local');
        $storage = rtrim($disk->path(''),DIRECTORY_SEPARATOR);
        $root = $storage.DIRECTORY_SEPARATOR.'attachments';
        clearstatcache(true);
        $before = @lstat($root);
        if (!is_array($before) || ($before['mode'] & 0170000)!==0040000
            || realpath($storage)!==$storage || realpath($root)!==$root
            || !is_readable($root) || !is_executable($root)) return $incomplete;

        $found=[]; $entries=0; $unreferenced=self::emptyCounts();
        try {
            foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
                if (++$entries>self::MAX_ENTRIES || hrtime(true)>$deadline) {
                    return ['complete'=>false,'reason'=>'scan-budget'];
                }
                $name=$entry->getFilename();
                $path=$root.DIRECTORY_SEPARATOR.$name;
                clearstatcache(true,$path);
                $stat=@lstat($path);
                if (!is_array($stat)) return ['complete'=>false,'reason'=>'entry-unavailable'];
                if (($stat['mode'] & 0170000)!==0100000 || realpath($path)!==$path) {
                    $state='unsafe';
                } elseif (!is_readable($path)) {
                    $state='unreadable';
                } else {
                    $state=$stat['nlink']===1 ? 'regular' : 'hardlinked';
                }
                if (isset($classes[$name])) {
                    $found[$name]=$state;
                } else {
                    // This is a flat directory entry not matched by the parser,
                    // not evidence that the file is orphaned or safe to remove.
                    $unreferenced[$state]++;
                }
            }
        } catch (\Throwable) {
            return $incomplete;
        }
        clearstatcache(true);
        $after=@lstat($root);
        if (hrtime(true)>$deadline || !is_array($after) || realpath($root)!==$root
            || $before['dev']!==$after['dev'] || $before['ino']!==$after['ino']
            || $before['mtime']!==$after['mtime'] || $before['ctime']!==$after['ctime']) {
            return ['complete'=>false,'reason'=>'directory-changed-or-budget'];
        }
        $counts=self::emptyCounts();
        $byClass=[]; $byShape=[];
        foreach (['public_only','restricted_only','mixed','historical_only'] as $class) {
            $byClass[$class]=self::emptyCounts();
            $byShape[$class]=array_fill_keys(['revision_only','single_row','multiple_rows_single_context','multiple_contexts'],self::emptyCounts());
        }
        foreach ($classes as $name=>$candidate) {
            $state=$found[$name]??'missing';
            $counts[$state]++;
            $byClass[$candidate['class']][$state]++;
            $byShape[$candidate['class']][$candidate['shape']][$state]++;
        }
        unset($unreferenced['missing']);
        return ['complete'=>true,'directory_entries'=>$entries,'candidates'=>$counts,
            'by_class'=>$byClass,'by_class_and_reference_shape'=>$byShape,'unmatched_entries'=>$unreferenced];
    }
}
