<?php

declare(strict_types=1);

namespace Tests;

use App\Services\EasyRpgRuntimePath;
use PHPUnit\Framework\TestCase;

final class EasyRpgRuntimePathTest extends TestCase
{
    public function test_canonical_paths_stay_inside_game_namespace(): void
    {
        $this->assertSame('rpg_rt.ldb',EasyRpgRuntimePath::forMember('.\/rpg_rt.ldb','Game/RPG_RT.LDB'));
        $this->assertSame('map0002.lmu',EasyRpgRuntimePath::forMember('.\/map0002.lmu','Map0002.lmu'));
        $this->assertSame('chipset/qa.png',EasyRpgRuntimePath::forMember('chipset\/qa','Game/ChipSet/QA.PNG'));
        foreach ([
            ['.\/save03.lsd','Game/Save03.lsd'],
            ['save\/save03','Game/Save/Save03.lsd'],
            ['.\/rpg_rt.ldb','Game/RPG_RT.LMT'],
            ['chipset\/qa','Game/CharSet/QA.PNG'],
            ['chipset\/other','Game/ChipSet/QA.PNG'],
            ['..\/qa','Game/QA.PNG'],
            ['picture\/bad','Game/Picture/bad.exe'],
            ['picture\/bad'."\n",'Game/Picture/bad'."\n".'.png'],
        ] as [$key,$member]) $this->assertNull(EasyRpgRuntimePath::forMember($key,$member));
    }
}
