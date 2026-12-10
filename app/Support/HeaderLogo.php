<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class HeaderLogo
{
    // Do not read the previous key: it may contain serialized stdClass data.
    public const CACHE_KEY = 'header.random_logo.v2';

    public static function current(): ?array
    {
        try {
            $logo = Cache::remember(self::CACHE_KEY, now()->addMinutes(10), static function (): ?array {
                $row = DB::table('logos')
                    ->leftJoin('users', 'logos.user_id', '=', 'users.id')
                    ->leftJoin('logo_votes', 'logos.id', '=', 'logo_votes.logo_id')
                    ->select(['logos.title', 'users.name', 'users.id', 'logos.id as logoid'])
                    ->whereNull('logos.deleted_at')->whereNull('logo_votes.deleted_at')
                    ->whereRaw('(logo_votes.up - logo_votes.down) > 0')
                    ->inRandomOrder()
                    ->first();

                return $row === null ? null : [
                    'logoid' => (int) $row->logoid,
                    'title' => (string) $row->title,
                    'id' => $row->id === null ? null : (int) $row->id,
                    'name' => (string) $row->name,
                ];
            });

            // An unexpected or corrupt cache value must not break every page.
            if (!is_array($logo) || !is_int($logo['logoid'] ?? null) || $logo['logoid'] <= 0
                || !is_string($logo['title'] ?? null) || !array_key_exists('id', $logo)
                || ($logo['id'] !== null && !is_int($logo['id']))
                || !is_string($logo['name'] ?? null)) {
                return null;
            }

            return $logo;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
        // Keep a rollback to the old header from reusing a stale logo.
        Cache::forget('header.random_logo');
    }
}
