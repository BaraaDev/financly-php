<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

function translationKeys(string $locale): array
{
    $keys = [];

    foreach (File::files(lang_path($locale)) as $file) {
        $group = $file->getFilenameWithoutExtension();
        $keys = array_merge($keys, array_map(
            fn (string $key): string => "{$group}.{$key}",
            array_keys(Arr::dot(require $file->getPathname())),
        ));
    }

    return $keys;
}

it('has every Arabic key in English and every English key in Arabic', function () {
    $arabic = translationKeys('ar');
    $english = translationKeys('en');

    expect(array_values(array_diff($arabic, $english)))->toBe([])
        ->and(array_values(array_diff($english, $arabic)))->toBe([]);

    $arabicJson = array_keys(json_decode(File::get(lang_path('ar.json')), true));
    $englishJson = array_keys(json_decode(File::get(lang_path('en.json')), true));

    expect(array_diff($arabicJson, $englishJson))->toBe([])->and(array_diff($englishJson, $arabicJson))->toBe([]);
});

it('falls back to Arabic for a text missing in English', function () {
    app('translator')->addLines(['nav.only_in_arabic' => 'نص عربي فقط'], 'ar');
    app()->setLocale('en');

    expect(__('nav.only_in_arabic'))->toBe('نص عربي فقط');
});

it('defaults to Arabic', function () {
    expect(config('app.locale'))->toBe('ar')->and(config('app.fallback_locale'))->toBe('ar');
});
