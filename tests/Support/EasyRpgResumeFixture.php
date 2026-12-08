<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Original synthetic, asset-free-in-origin RPG2000 game data.
 * Format reference: https://wiki.easyrpg.org/development/data-structure-reference
 * Chunk identifiers checked against liblcf's published format headers.
 * All artwork is generated here; no distributed game, RTP, or external fixture.
 */
final class EasyRpgResumeFixture
{
    private static function ber(int $n): string
    {
        $out=chr($n&127);
        while (($n >>= 7)>0) $out=chr(($n&127)|128).$out;
        return $out;
    }

    private static function fields(array $fields): string
    {
        $out='';
        foreach ($fields as $id=>$value) {
            $bytes=is_int($value)?self::ber($value):$value;
            $out.=self::ber($id).self::ber(strlen($bytes)).$bytes;
        }
        return $out."\0";
    }

    private static function records(array $rows): string
    {
        $out=self::ber(count($rows));
        foreach ($rows as $id=>$fields) $out.=self::ber($id).self::fields($fields);
        return $out;
    }

    private static function png(int $w,int $h,string $kind): string
    {
        $im=imagecreate($w,$h);
        $transparent=imagecolorallocate($im,255,0,255);
        imagecolortransparent($im,$transparent);
        $green=imagecolorallocate($im,20,180,60);
        $blue=imagecolorallocate($im,20,80,220);
        $red=imagecolorallocate($im,210,40,30);
        $white=imagecolorallocate($im,245,245,245);
        if ($kind==='chipset') {
            // Different opaque tiles, with a transparent first upper-layer tile.
            imagefilledrectangle($im,0,0,$w-1,$h-1,$green);
            imagefilledrectangle($im,0,0,287,255,$blue);
            imagefilledrectangle($im,288,0,383,255,$red);
            // Block E tiles 1/2 (maps A/B) and transparent block F tile 0.
            imagefilledrectangle($im,208,0,223,15,$green);
            imagefilledrectangle($im,224,0,239,15,$red);
            imagefilledrectangle($im,288,128,303,143,$transparent);
        } elseif ($kind==='charset') {
            // Every frame is a simple visible synthetic sprite.
            for ($x=0;$x<$w;$x+=24) for ($y=0;$y<$h;$y+=32)
                imagefilledrectangle($im,$x+8,$y+8,$x+15,$y+23,$white);
        } else {
            imagefilledrectangle($im,0,0,$w-1,$h-1,$blue);
        }
        ob_start();
        imagepng($im);
        $bytes=ob_get_clean();
        imagedestroy($im);
        if (!is_string($bytes)) throw new \RuntimeException('Fixture image failed.');
        return $bytes;
    }

    public static function members(): array
    {
        $actor=[1=>'QA Hero',3=>'QA',7=>1,8=>50,31=>str_repeat(pack('v',100),300)];
        $chipset=[1=>'QA tiles',2=>'QA',3=>str_repeat(pack('v',1),162),
            4=>str_repeat(chr(15),162),5=>str_repeat(chr(15),144)];
        $system=[19=>'QA',21=>1,22=>pack('v',1)];
        $database="\x0bLcfDataBase".self::fields([
            11=>self::records([1=>$actor]),16=>self::records([1=>[1=>'QA terrain']]),
            20=>self::records([1=>$chipset]),
            // Explicit RPG2000 menu labels for the native save-menu journey.
            21=>self::fields([106=>'Item',107=>'Skill',108=>'Equip',110=>'Save',112=>'Quit',
                146=>'Select a save slot',148=>'File']),22=>self::fields($system),
        ]);
        $maps=[0=>[1=>'QA Test'],1=>[1=>'Start',4=>1,31=>2,32=>2,33=>2],
            2=>[1=>'Saved A',4=>1,31=>2,32=>2,33=>2],3=>[1=>'Saved B',4=>1,31=>2,32=>2,33=>2],
            4=>[1=>'Save-enabled A',4=>1,31=>2,32=>2,33=>1],5=>[1=>'Save-enabled B',4=>1,31=>2,32=>2,33=>1]];
        $tree="\x0aLcfMapTree".self::records($maps).self::ber(6)."\x00\x01\x02\x03\x04\x05".self::ber(1)
            .self::fields([1=>1,2=>5,3=>5]);
        $files=['RPG_RT.ldb'=>$database,'RPG_RT.lmt'=>$tree,
            // All authored strings are ASCII/UTF-8; do not let ICU guess a legacy codepage.
            'RPG_RT.ini'=>"[RPG_RT]\r\nGameTitle=RMArchiv QA\r\nFullPackageFlag=1\r\n[EasyRPG]\r\nEncoding=65001\r\n",
            'ChipSet/QA.png'=>self::png(480,256,'chipset'),
            'CharSet/QA.png'=>self::png(288,256,'charset'),
            'System/QA.png'=>self::png(160,80,'system'),
        ];
        // Maps 4/5 explicitly allow the standard game-menu Save action (LMT 0x21=1).
        // No interpreter event or debug-key dependency. Their green/red tiles
        // distinguish the actual game scene from the blue synthetic system UI.
        foreach ([1,2,3,4,5] as $map) {
            $tile=5000+($map>=4?$map-3:$map-1);
            $files[sprintf('Map%04d.lmu',$map)]="\x0aLcfMapUnit".self::fields([
                1=>1,2=>20,3=>15,71=>str_repeat(pack('v',$tile),300),
                72=>str_repeat(pack('v',10000),300),81=>self::records([]),
            ]);
        }
        return $files;
    }

    /** Representative historical alternatives, all authored synthetic bytes. */
    public static function historicalMembers(array $members): array
    {
        $image=imagecreatefromstring($members['ChipSet/QA.png']);
        if ($image===false) throw new \RuntimeException('Synthetic alternate image failed.');
        ob_start();
        try {
            if (!imagebmp($image)) throw new \RuntimeException('Synthetic BMP failed.');
            $alternate=ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (!is_string($alternate)||!str_starts_with($alternate,'BM')) {
            throw new \RuntimeException('Synthetic BMP failed.');
        }
        return ['ChipSet/QA.bmp'=>$alternate]+$members+['RPG_RT.exe'=>'inert synthetic native extra'];
    }

    public static function save(int $map,string $name): string
    {
        $substitutions=implode('',array_map('chr',range(0,143)));
        return base64_encode("\x0bLcfSaveData".self::fields([
            100=>self::fields([1=>pack('e',46000.0),11=>$name,12=>1,13=>100]),
            101=>self::fields([21=>'QA',121=>1,122=>1,123=>1,124=>1,131=>1]),
            // Explicit neutral screen tint in the stored game state.
            102=>self::fields([1=>100,2=>100,3=>100,4=>100,11=>pack('e',100.0),12=>pack('e',100.0),13=>pack('e',100.0),14=>pack('e',100.0)]),
            104=>self::fields([1=>1,11=>$map,12=>5,13=>5,21=>2,22=>2,37=>4,73=>'QA']),
            108=>self::records([1=>[1=>$name,11=>'QA',31=>1,71=>100,72=>100]]),
            109=>self::fields([1=>1,2=>pack('v',1),21=>10*$map]),
            111=>self::fields([1=>0,2=>0,5=>1,11=>self::records([]),21=>$substitutions,22=>$substitutions]),
        ]));
    }
}
