<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerArchive;
use App\Services\PlayerZipEntryTypeReview;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class PlayerZipEntryTypeReviewTest extends TestCase
{
    public function test_diagnostic_explains_but_never_changes_existing_entry_policy(): void
    {
        $cases = [
            [ZipArchive::OPSYS_DOS,0x10,false,'dos_directory_without_slash'],
            [ZipArchive::OPSYS_DOS,0x08,false,'dos_volume_label'],
            [ZipArchive::OPSYS_DOS,0x18,true,'dos_volume_label'],
            [ZipArchive::OPSYS_DOS,0x10,true,null],
            [ZipArchive::OPSYS_DOS,0x20,false,null],
            [ZipArchive::OPSYS_UNIX,0120777 << 16,false,'unix_symlink'],
            [ZipArchive::OPSYS_UNIX,0010644 << 16,false,'unix_special'],
            [ZipArchive::OPSYS_UNIX,0040755 << 16,false,'unix_type_mismatch'],
            [ZipArchive::OPSYS_UNIX,0100644 << 16,true,'unix_type_mismatch'],
            [ZipArchive::OPSYS_UNIX,0100644 << 16,false,null],
            [ZipArchive::OPSYS_UNIX,0040755 << 16,true,null],
            [ZipArchive::OPSYS_UNIX,0,false,null],
        ];
        foreach ($cases as [$opsys,$attrs,$directory,$reason]) {
            $this->assertSame($reason,PlayerZipEntryTypeReview::rejection($opsys,$attrs,$directory));
            $this->assertSame($reason===null,PlayerArchive::entryTypeMatches($opsys,$attrs,$directory));
        }
    }
}
