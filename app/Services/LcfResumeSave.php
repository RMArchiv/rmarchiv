<?php

declare(strict_types=1);

namespace App\Services;

/** Conservative LCF envelope check, not a full EasyRPG interpreter. */
final class LcfResumeSave
{
    /** Decode an unsigned, bounded big-endian base-128 field. */
    private static function number(string $bytes, int &$at): ?int
    {
        $value=0;
        for ($i=0;$i<5;$i++) {
            if ($at>=strlen($bytes)) return null;
            $byte=ord($bytes[$at++]);
            $value=$value*128+($byte&127);
            if ($value>4294967295) return null;
            if (($byte&128)===0) return $value;
        }
        return null;
    }

    /** Read a single chunk stream. Reject duplicate fields and truncated data. */
    private static function chunks(string $bytes): ?array
    {
        $at=0;
        $result=[];
        while ($at<strlen($bytes)) {
            $id=self::number($bytes,$at);
            if ($id===null) return null;
            if ($id===0) return $at===strlen($bytes)?$result:null;
            $size=self::number($bytes,$at);
            if ($size===null || $size>strlen($bytes)-$at || isset($result[$id])) return null;
            $result[$id]=substr($bytes,$at,$size);
            $at+=$size;
            if (count($result)>1024) return null;
        }
        // Some historical files end at the last complete chunk.
        return $result;
    }

    public static function mapId(string $bytes): ?int
    {
        if (strlen($bytes)>49151 || !str_starts_with($bytes,"\x0bLcfSaveData")) return null;
        $save=self::chunks(substr($bytes,12));
        if ($save===null || !isset($save[104])) return null;
        $party=self::chunks($save[104]);
        if ($party===null || !isset($party[11])) return null;
        $at=0;
        $map=self::number($party[11],$at);
        return $map!==null && $at===strlen($party[11]) && $map>=1 && $map<=9999?$map:null;
    }
}
