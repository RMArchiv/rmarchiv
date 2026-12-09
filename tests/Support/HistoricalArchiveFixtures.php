<?php

declare(strict_types=1);

namespace Tests\Support;

/** Synthetic stored archive members; no original games or executables. */
final class HistoricalArchiveFixtures
{
    public static function archives(): array
    {
        return [
            ['rar4','rar',base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAAApsXQAgCsAHQAAAB0AAAADUvH60gAAIVAUMAsApIEAAGZpeHR1cmUudHh0c3ludGhldGljIGhpc3RvcmljYWwgZml4dHVyZQoEsHsAAAcA',true)],
            ['rar5','rar',base64_decode('UmFyIRoHAQDFGjMyAwEAANSMI0AaAgIdBB2kgwJS8frSAAELZml4dHVyZS50eHRzeW50aGV0aWMgaGlzdG9yaWNhbCBmaXh0dXJlChmyOjUDBQAA',true)],
            ['7zip','7z',base64_decode('N3q8ryccAAMlvcTRJwAAAAAAAABKAAAAAAAAAOlN2+IAOZ5KAQH8ovzUHDZoDlcmMKFRFJ9U1NpHERO3Y0RcBRmv//ux4AABBAYAAQknAAcLAQABIwMBAQVdAACAAAwdAAgKAVLx+tIAAAUBERkAZgBpAHgAdAB1AHIAZQAuAHQAeAB0AAAAFQYBACCApIEAAA==',true)],
            ['lha','lzh',base64_decode('IdotbGgwLR0AAAAdAAAAAAAhUCAAC2ZpeHR1cmUudHh0eZhzeW50aGV0aWMgaGlzdG9yaWNhbCBmaXh0dXJlCgA=',true)],
            ['gzip','gz',gzencode("synthetic historical fixture\n")],
            ['zip','zip',ArchiveFixtures::zipBytes("synthetic historical fixture\n")],
        ];
    }
}
