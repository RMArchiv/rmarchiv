<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Exact, reversible synthetic preview fixtures for the DEV QA account only. */
final class ResourceMediaQaFixtures
{
    private const MARKER='RMArchiv QA SYNTHETIC ONLY';
    private const RECEIPT='current.json';

    private function privateReceiptPath(): string
    {
        $disk=Storage::disk('qa_resource_fixtures');
        $root=rtrim($disk->path(''),DIRECTORY_SEPARATOR);
        if (!is_dir($root) && !@mkdir($root,0700,true) && !is_dir($root)) {
            throw new RuntimeException('Private fixture receipt directory unavailable.');
        }
        if (is_link($root) || realpath($root)!==$root) throw new RuntimeException('Private fixture receipt path invalid.');
        @chmod($root,0700);
        $stat=@lstat($root);
        if (!is_array($stat) || ($stat['mode']&0170000)!==0040000 || ($stat['mode']&0777)!==0700
            || (function_exists('posix_geteuid') && $stat['uid']!==posix_geteuid())) {
            throw new RuntimeException('Private fixture receipt directory is not owner-only.');
        }
        return $disk->path(self::RECEIPT);
    }

    private function png(): string
    {
        if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('PNG fixture encoder unavailable.');
        $image=imagecreatetruecolor(288,256);
        if (!$image) throw new RuntimeException('PNG fixture creation failed.');
        try {
            imagealphablending($image,false);
            imagesavealpha($image,true);
            imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
            for ($y=0;$y<8;$y++) {
                // Twelve 24x32 frames per row: three frames for each of four characters.
                for ($x=0;$x<12;$x++) {
                    $color=imagecolorallocate($image,($x*31+$y*7)%240,($y*29+$x*5)%240,($x*13+$y*17)%240);
                    imagefilledrectangle($image,$x*24,$y*32,($x+1)*24-1,($y+1)*32-1,$color);
                    $ink=imagecolorallocate($image,255-($x*19),255-($y*17),220);
                    imagefilledellipse($image,$x*24+12,$y*32+16,12,12,$ink);
                }
            }
            ob_start();
            imagepng($image);
            $bytes=ob_get_clean();
            if (!is_string($bytes) || !str_starts_with($bytes,"\x89PNG\r\n\x1a\n")) {
                throw new RuntimeException('PNG fixture encoding failed.');
            }
            return $bytes;
        } finally {
            imagedestroy($image);
        }
    }

    private function wav(): string
    {
        $rate=8000;
        $samples=str_repeat("\x80",$rate*31);
        $format='fmt '.pack('VvvVVvv',16,1,1,$rate,$rate,1,8);
        $data='data'.pack('V',strlen($samples)).$samples;
        $chunks=$format.$data;
        return 'RIFF'.pack('V',4+strlen($chunks)).'WAVE'.$chunks;
    }

    private function script(string $token): string
    {
        return "// ".self::MARKER." ".$token."\n"
            ."const qaFixture = '<script id=\"rmarchiv-qa-fixture-execution\">not executable</script>';\n"
            ."// Preview only. This source is never evaluated.\n";
    }

    private function writeFile(string $relative,string $bytes): array
    {
        $disk=Storage::disk('local');
        $root=realpath($disk->path(''));
        $directory=$disk->path('resources');
        if (!is_dir($directory) && !@mkdir($directory,0750,true) && !is_dir($directory)) {
            throw new RuntimeException('Synthetic media directory unavailable.');
        }
        if (is_link($directory) || realpath($directory)!==$root.DIRECTORY_SEPARATOR.'resources') {
            throw new RuntimeException('Synthetic media directory is not canonical.');
        }
        $path=$disk->path($relative);
        if (file_exists($path) || is_link($path)) throw new RuntimeException('Synthetic media destination already exists.');
        $old=umask(0077);
        try {
            $handle=@fopen($path,'xb');
            if (!is_resource($handle)) throw new RuntimeException('Synthetic media file could not be created.');
            try {
                if (@fwrite($handle,$bytes)!==strlen($bytes) || !@fflush($handle)) {
                    throw new RuntimeException('Synthetic media write was incomplete.');
                }
                if (function_exists('fsync') && !@fsync($handle)) throw new RuntimeException('Synthetic media sync failed.');
                $stat=fstat($handle);
            } finally {fclose($handle);}
        } finally {umask($old);}
        @chmod($path,0600);
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if (!is_array($stat) || ($stat['mode']&0170000)!==0100000 || ($stat['mode']&0777)!==0600
            || $stat['nlink']!==1 || $stat['size']!==strlen($bytes) || realpath($path)!==$path) {
            @unlink($path);
            throw new RuntimeException('Synthetic media file metadata mismatch.');
        }
        return ['path'=>$relative,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    }

    private function writeReceipt(array $receipt): void
    {
        $path=$this->privateReceiptPath();
        if (file_exists($path) || is_link($path)) throw new RuntimeException('A synthetic fixture receipt already exists.');
        $old=umask(0077);
        try {
            $handle=@fopen($path,'xb');
            if (!is_resource($handle)) throw new RuntimeException('Private fixture receipt could not be created.');
            try {
                $json=json_encode($receipt,JSON_THROW_ON_ERROR)."\n";
                if (@fwrite($handle,$json)!==strlen($json) || !@fflush($handle)) {
                    throw new RuntimeException('Private fixture receipt write failed.');
                }
                if (function_exists('fsync') && !@fsync($handle)) throw new RuntimeException('Private fixture receipt sync failed.');
            } finally {fclose($handle);}
        } finally {umask($old);}
        @chmod($path,0600);
        $stat=@lstat($path);
        if (!is_array($stat) || ($stat['mode']&0170000)!==0100000 || ($stat['mode']&0777)!==0600
            || $stat['nlink']!==1 || $stat['size']>65536 || realpath($path)!==$path) {
            @unlink($path);
            throw new RuntimeException('Private fixture receipt metadata mismatch.');
        }
    }

    private function readReceipt(): array
    {
        $path=$this->privateReceiptPath();
        $stat=@lstat($path);
        if (!is_array($stat) || is_link($path) || ($stat['mode']&0170000)!==0100000
            || ($stat['mode']&0777)!==0600 || $stat['nlink']!==1 || $stat['size']>65536
            || realpath($path)!==$path
            || (function_exists('posix_geteuid') && $stat['uid']!==posix_geteuid())) {
            throw new RuntimeException('Private fixture receipt is unavailable or unsafe.');
        }
        $receipt=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($receipt) || ($receipt['version']??null)!==1
            || ($receipt['marker']??null)!==self::MARKER || !is_string($receipt['token']??null)
            || !preg_match('/\\A[a-f0-9]{16}\\z/',$receipt['token'])
            || !is_string($receipt['backup_id']??null)
            || !preg_match('/\\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\\z/',$receipt['backup_id'])
            || !is_array($receipt['resources']??null) || count($receipt['resources'])!==3
            || !is_int($receipt['owner_id']??null)) {
            throw new RuntimeException('Private fixture receipt is invalid.');
        }
        return $receipt;
    }

    public function create(User $owner,string $backupId): array
    {
        if ($owner->name!=='RMArchiv-QA' || $owner->isBanned()
            || !preg_match('/\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\z/',$backupId)) {
            throw new RuntimeException('Synthetic fixture owner or backup receipt invalid.');
        }
        if (DB::table('resources')->where('title','like',self::MARKER.'%')->exists()) {
            throw new RuntimeException('A previous synthetic resource fixture is still present.');
        }
        $receiptPath=$this->privateReceiptPath();
        if (file_exists($receiptPath) || is_link($receiptPath)) throw new RuntimeException('A synthetic fixture receipt already exists.');
        $token=bin2hex(random_bytes(8));
        $files=[
            ['type'=>'gfx','cat'=>'charset','content_type'=>'image','suffix'=>'charset.png','bytes'=>$this->png(),'title'=>'Charset PNG'],
            ['type'=>'sfx','cat'=>'music','content_type'=>'audio','suffix'=>'audio.wav','bytes'=>$this->wav(),'title'=>'WAV Audio'],
            ['type'=>'scripts','cat'=>'fixture','content_type'=>'archive','suffix'=>'script.js','bytes'=>$this->script($token),'title'=>'Inert JavaScript'],
        ];
        $written=[];$ids=[];
        try {
            foreach ($files as $index=>$file) {
                $relative='resources/qa-synthetic-'.$token.'-'.$file['suffix'];
                $written[]=$this->writeFile($relative,$file['bytes']);
                $files[$index]['path']=$relative;
            }
            $ownerId=(int)$owner->id;
            DB::transaction(function () use ($files,$ownerId,&$ids) {
                foreach ($files as $file) {
                    $ids[]=(int)DB::table('resources')->insertGetId([
                        'type'=>$file['type'],'cat'=>$file['cat'],'user_id'=>$ownerId,
                        'title'=>self::MARKER.' '.$file['title'],
                        'desc_md'=>'Synthetic QA fixture only. No user content. Remove after acceptance.',
                        'desc_html'=>'<p>Synthetic QA fixture only. No user content. Remove after acceptance.</p>',
                        'content_type'=>$file['content_type'],'content_path'=>$file['path'],
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
            },3);
            $receipt=[
                'version'=>1,'marker'=>self::MARKER,'token'=>$token,'backup_id'=>$backupId,
                'created_at'=>now()->utc()->toIso8601String(),'owner_id'=>$ownerId,
                'resources'=>[],
            ];
            foreach ($files as $index=>$file) {
                $receipt['resources'][]=[
                    'id'=>$ids[$index],'type'=>$file['type'],'cat'=>$file['cat'],
                    'title'=>self::MARKER.' '.$file['title'],'content_type'=>$file['content_type'],
                    'desc_md'=>'Synthetic QA fixture only. No user content. Remove after acceptance.',
                    'desc_html'=>'<p>Synthetic QA fixture only. No user content. Remove after acceptance.</p>',
                    'content_path'=>$file['path'],'bytes'=>$written[$index]['bytes'],
                    'sha256'=>$written[$index]['sha256'],
                ];
            }
            $this->writeReceipt($receipt);
            return ['resources'=>count($ids),'files'=>count($written)];
        } catch (Throwable $error) {
            if ($ids) DB::table('resources')->whereIn('id',$ids)->delete();
            foreach ($written as $file) {
                $path=Storage::disk('local')->path($file['path']);
                if (is_file($path) && !is_link($path)) @unlink($path);
            }
            throw $error;
        }
    }

    private function references(array $ids): bool
    {
        $db=DB::connection('mysql');
        // Never delete a fixture that acquired a legacy polymorphic relation.
        foreach (['comments','tag_relations','user_reports'] as $table) {
            if ($db->table($table)->where('content_type','resource')->whereIn('content_id',$ids)->exists()) return true;
        }
        foreach ([
            'user_resource_favorites'=>['resource_id'],
            'user_resource_collection_items'=>['resource_id'],
            'resource_metadata_claims'=>['resource_id'],
        ] as $table=>$columns) {
            if (!$db->getSchemaBuilder()->hasTable($table)) continue;
            foreach ($columns as $column) {
                if ($db->table($table)->whereIn($column,$ids)->exists()) return true;
            }
        }
        return false;
    }

    public function cleanup(): array
    {
        $receipt=$this->readReceipt();
        $ids=array_values(array_map(fn($row)=>(int)($row['id']??0),$receipt['resources']));
        if (count($ids)!==3 || min($ids)<1 || count(array_unique($ids))!==3) {
            throw new RuntimeException('Synthetic fixture identity mismatch.');
        }
        $disk=Storage::disk('local');
        foreach ($receipt['resources'] as $row) {
            $expectedPath=match($row['type']??null) {
                'gfx'=>'resources/qa-synthetic-'.$receipt['token'].'-charset.png',
                'sfx'=>'resources/qa-synthetic-'.$receipt['token'].'-audio.wav',
                'scripts'=>'resources/qa-synthetic-'.$receipt['token'].'-script.js',
                default=>null,
            };
            if (!is_string($row['content_path']??null) || $row['content_path']!==$expectedPath
                || !is_string($row['sha256']??null) || !preg_match('/\A[a-f0-9]{64}\z/',$row['sha256'])
                || !is_int($row['bytes']??null)) {
                throw new RuntimeException('Synthetic fixture path receipt invalid.');
            }
            $resource=DB::table('resources')->where('id',$row['id'])->first();
            if ($resource && ((int)$resource->user_id!==$receipt['owner_id']
                || $resource->title!==$row['title'] || $resource->type!==$row['type']
                || $resource->cat!==$row['cat'] || $resource->content_type!==$row['content_type']
                || $resource->desc_md!==$row['desc_md'] || $resource->desc_html!==$row['desc_html']
                || $resource->content_path!==$row['content_path'])) {
                throw new RuntimeException('Synthetic resource changed after creation.');
            }
            $path=$disk->path($row['content_path']);
            if (file_exists($path) || is_link($path)) {
                $stat=@lstat($path);
                if (!is_array($stat) || is_link($path) || ($stat['mode']&0170000)!==0100000
                    || $stat['nlink']!==1 || $stat['size']!==$row['bytes']
                    || !hash_equals($row['sha256'],(string)hash_file('sha256',$path))
                    || realpath($path)!==$path) {
                    throw new RuntimeException('Synthetic media changed after creation.');
                }
            }
        }
        if ($this->references($ids)) throw new RuntimeException('Synthetic resource acquired an external reference.');
        foreach ($receipt['resources'] as $row) {
            $path=$disk->path($row['content_path']);
            if (is_file($path) && !is_link($path) && !@unlink($path)) {
                throw new RuntimeException('Synthetic media cleanup failed.');
            }
        }
        DB::transaction(function () use ($ids) {
            DB::table('resources')->whereIn('id',$ids)->delete();
        },3);
        if (DB::table('resources')->whereIn('id',$ids)->exists()) {
            throw new RuntimeException('Synthetic resource rows remain after cleanup.');
        }
        foreach ($receipt['resources'] as $row) {
            $path=$disk->path($row['content_path']);
            if (file_exists($path) || is_link($path)) throw new RuntimeException('Synthetic media remains after cleanup.');
        }
        $receiptPath=$this->privateReceiptPath();
        if (!@unlink($receiptPath)) throw new RuntimeException('Private fixture receipt cleanup failed.');
        return ['resources'=>count($ids),'files'=>count($ids)];
    }
}
