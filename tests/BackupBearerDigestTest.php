<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupTokens;
use PHPUnit\Framework\TestCase;

final class BackupBearerDigestTest extends TestCase
{
    public function test_exact_bearer_grammar_and_digest(): void
    {
        $raw=bin2hex(random_bytes(32));
        $expected=hash('sha256',$raw);
        $this->assertTrue(hash_equals($expected,BackupTokens::bearerDigest('Bearer '.$raw)??''));
        $this->assertTrue(hash_equals($expected,BackupTokens::bearerDigest('bearer '.$raw)??''));
        foreach ([null,'','Basic '.$raw,'Bearer  '.$raw,'Bearer '.$raw.' ',
            'Bearer '.$raw."\n",'Bearer A'.substr($raw,1),'Bearer '.substr($raw,1),
            'Bearer '.$raw.$raw,'Bearer '.$raw.', Bearer '.$raw,$raw] as $header) {
            $this->assertNull(BackupTokens::bearerDigest($header));
        }
    }
}
