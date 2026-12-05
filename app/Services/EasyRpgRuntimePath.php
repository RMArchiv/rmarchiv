<?php

declare(strict_types=1);

namespace App\Services;

/** Canonical game-relative paths for the browser virtual filesystem.
 * Never infer a disk path from this header. Archive reads remain ID-bound.
 */
final class EasyRpgRuntimePath
{
    public static function forMember(string $key,string $filename): ?string
    {
        $key=str_replace('\/','/',$key);
        $name=mb_strtolower(basename($filename),'UTF-8');
        if (str_starts_with($key,'./')) {
            $root=substr($key,2);
            if ($root===$name && (in_array($root,['rpg_rt.ldb','rpg_rt.lmt','rpg_rt.ini','rpg_rt.dat'],true)
                || preg_match('/\Amap[0-9]{4}\.lmu\z/',$root))) return $root;
            return null;
        }
        $parts=explode('/',$key);
        if (count($parts)!==2 || !in_array($parts[0],PlayerIndexBuilder::ASSET_FOLDERS,true)
            || mb_strtolower(basename(dirname($filename)),'UTF-8')!==$parts[0]
            || preg_match('/[\x00-\x1f\x7f\/\\\\]/u',$name)!==0
            || !preg_match('/\.(?:png|bmp|xyz|jpg|jpeg|webp|wav|mid|midi|ogg|mp3|flac|wma|mod|xm|it|s3m|opus|aif|aiff)\z/',$name)
            || preg_replace('/\.[a-z0-9]+\z/','',$name)!==$parts[1]) return null;
        $path=$parts[0].'/'.$name;
        return strlen($path)<=1024?$path:null;
    }
}
