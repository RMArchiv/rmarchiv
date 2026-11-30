<?php

namespace App\Services;

/**
 * Save payloads are opaque: EasyRPG base64 and MV JSON/compressed data are
 * both supported. Never log or reinterpret the contents during persistence.
 */
final class SavegamePayload
{
    // BLOB capacity in the existing schema; do not silently truncate.
    public const MAX_BYTES = 65535;

    public static function validSlot(mixed $slot): bool
    {
        return (is_int($slot) || (is_string($slot) && ctype_digit($slot)))
            && (int) $slot >= 0 && (int) $slot <= 99;
    }

    public static function validData(mixed $data): bool
    {
        return is_string($data) && $data !== '' && strlen($data) <= self::MAX_BYTES;
    }

    public static function validBatch(mixed $slots): bool
    {
        if (!is_array($slots) || count($slots) === 0 || count($slots) > 100) {
            return false;
        }
        foreach ($slots as $slot => $data) {
            if (!self::validSlot($slot) || !self::validData($data)) {
                return false;
            }
        }
        return true;
    }
}
