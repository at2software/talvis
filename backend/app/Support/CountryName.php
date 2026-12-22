<?php

namespace App\Support;

use Locale;

class CountryName {
    private const POSTAL_NAMES = [
        'US' => ['de' => 'USA', 'en' => 'USA'],
        'GB' => ['de' => 'Großbritannien', 'en' => 'United Kingdom'],
    ];

    public static function for(string $code, string $lang): ?string {
        $code     = strtoupper(trim($code));
        $fallback = config('country-codes')[$code] ?? null;
        if ($fallback === null) {
            return null;
        }
        if (isset(self::POSTAL_NAMES[$code][$lang])) {
            return self::POSTAL_NAMES[$code][$lang];
        }
        return extension_loaded('intl') ? (Locale::getDisplayRegion("-$code", $lang) ?: $fallback) : $fallback;
    }
    public static function forAddress(string $code, string $lang): string {
        $name = self::for($code, $lang) ?? "--$code--";
        return mb_strtoupper(str_replace('ß', 'ss', $name));
    }
}
