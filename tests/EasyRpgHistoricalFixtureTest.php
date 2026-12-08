<?php

declare(strict_types=1);

namespace Tests;

use App\Services\EasyRpgRuntimePath;
use PHPUnit\Framework\TestCase;
use Tests\Support\EasyRpgResumeFixture;

final class EasyRpgHistoricalFixtureTest extends TestCase
{
    public function test_historical_fixture_contains_two_valid_assets_and_inert_extra(): void
    {
        $baseline=EasyRpgResumeFixture::members();
        $historical=EasyRpgResumeFixture::historicalMembers($baseline);
        $this->assertSame('ChipSet/QA.bmp',array_key_first($historical));
        $this->assertCount(count($baseline)+2,$historical);
        foreach ($baseline as $name=>$bytes) $this->assertSame($bytes,$historical[$name]);
        $bmp=getimagesizefromstring($historical['ChipSet/QA.bmp']);
        $png=getimagesizefromstring($historical['ChipSet/QA.png']);
        $this->assertSame([480,256,IMAGETYPE_BMP],array_slice($bmp,0,3));
        $this->assertSame([480,256,IMAGETYPE_PNG],array_slice($png,0,3));
        $this->assertNotSame(hash('sha256',$historical['ChipSet/QA.bmp']),hash('sha256',$historical['ChipSet/QA.png']));
        $this->assertSame('inert synthetic native extra',$historical['RPG_RT.exe']);
        $this->assertSame('chipset/qa.bmp',EasyRpgRuntimePath::forMember('chipset\\/qa','Historical Game/ChipSet/QA.bmp'));
        $this->assertSame('chipset/qa.png',EasyRpgRuntimePath::forMember('chipset\\/qa','Historical Game/ChipSet/QA.png'));
        $this->assertNull(EasyRpgRuntimePath::forMember('.\\/rpg_rt.exe','Historical Game/RPG_RT.exe'));
    }
}
