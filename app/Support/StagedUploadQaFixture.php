<?php

declare(strict_types=1);

namespace App\Support;

/** Original synthetic ZIP, unique per invocation through its EOCD comment. */
final class StagedUploadQaFixture
{
    private const ZIP = 'UEsDBBQAAAAAAAAAIShOMbyrJwAAACcAAAALAAAAZml4dHVyZS50eHRSTUFyY2hpdi1RQS1URVNUIGFyY2hpdmUgbGlmZWN5Y2xlIDQ2MgpQSwECFAMUAAAAAAAAACEoTjG8qycAAAAnAAAACwAAAAAAAAAAAAAAgAEAAAAAZml4dHVyZS50eHRQSwUGAAAAAAEAAQA5AAAAUAAAAAAA';

    public static function bytes(string $marker): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $marker)) {
            throw new \InvalidArgumentException('Invalid synthetic QA marker.');
        }
        // Fixed stored ZIP member from the existing synthetic lifecycle fixture.
        $zip = base64_decode(self::ZIP, true);
        $comment = 'RMArchiv-QA-TEST-469-'.$marker;
        return substr($zip, 0, -2).pack('v', strlen($comment)).$comment;
    }
}
