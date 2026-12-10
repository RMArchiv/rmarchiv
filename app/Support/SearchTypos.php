<?php

declare(strict_types=1);

namespace App\Support;

/** Bounded, literal, one-edit fallback; no user-controlled regex syntax. */
final class SearchTypos
{
    public static function pattern(string $term): ?string
    {
        // Keep the original raw input bound, and compose only for the
        // regex fallback. Literal matching and displayed URLs stay intact.
        if (!mb_check_encoding($term, 'UTF-8') || mb_strlen($term) > 32) return null;
        $term = \Normalizer::normalize($term, \Normalizer::FORM_C);
        if ($term === false || mb_strlen($term) < 5 || mb_strlen($term) > 32
            || !preg_match('/\A[\p{L}\p{N}]+(?: [\p{L}\p{N}]+)*\z/u', $term)
            || !preg_match('/\p{L}/u', $term)) return null;

        $chars = preg_split('//u', $term, -1, PREG_SPLIT_NO_EMPTY);
        $length = count($chars);
        $variants = [];
        // Input is restricted to literal letters/digits/spaces. The only
        // variable regex token accepts a single letter, digit or space.
        $one = '[\p{L}\p{N} ]';
        for ($i = 0; $i <= $length; $i++) {
            $left = implode('', array_slice($chars, 0, $i));
            $right = implode('', array_slice($chars, $i));
            $variants[] = $left.$one.$right; // Missing character.
            if ($i === $length) break;
            $tail = implode('', array_slice($chars, $i + 1));
            $variants[] = $left.$tail; // Extra character.
            $variants[] = $left.$one.$tail; // Replacement.
            if ($i + 1 < $length && $chars[$i] !== $chars[$i+1]) {
                $variants[] = $left.$chars[$i+1].$chars[$i].implode('', array_slice($chars, $i+2));
            }
        }
        return '(^|[^\p{L}\p{N}])('.implode('|', array_unique($variants)).')($|[^\p{L}\p{N}])';
    }

    /** Column names are internal constants, never request parameters. */
    public static function sql(string $column): string
    {
        return "CONVERT($column USING utf8mb4) COLLATE utf8mb4_unicode_ci REGEXP ?";
    }
}
