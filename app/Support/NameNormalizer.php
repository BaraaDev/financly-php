<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normalizes names for search and duplicate detection: case, Arabic letter variants, diacritics and spacing.
 */
class NameNormalizer
{
    public static function normalize(string $name): string
    {
        $name = Str::lower(trim($name));

        // Arabic diacritics (tashkeel) and tatweel.
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name) ?? $name;

        $name = strtr($name, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ئ' => 'ي',
            'ة' => 'ه',
            'ؤ' => 'و',
        ]);

        return preg_replace('/\s+/u', ' ', $name) ?? $name;
    }

    public static function phone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/[^\d+]/', '', $phone) ?? '';

        return $digits === '' ? null : $digits;
    }
}
