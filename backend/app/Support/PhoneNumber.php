<?php

namespace App\Support;

final class PhoneNumber {
    public static function normalize(string $phoneNumber, string $countryContext = 'DE'): string {
        $raw = preg_replace(['/\(0\)/', '/^\s*00/'], [' ', '+'], $phoneNumber);
        if (preg_match('/[a-z]/i', $raw)) {
            return trim($phoneNumber);
        }
        $groups = preg_split('/\D+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (! $groups) {
            return trim($phoneNumber);
        }

        if (str_starts_with(ltrim($raw), '+') || self::isBareCountryCode($groups)) {
            $countryCode = self::countryCodePrefix(implode('', $groups));
            if ($countryCode === null) {
                return trim($phoneNumber);
            }
            $groups[0] = substr($groups[0], strlen($countryCode));
            if ($groups[0] === '') {
                array_shift($groups);
            }
        } elseif (str_starts_with($groups[0], '0')) {
            $codes       = config('phone-countries.country_codes', []);
            $countryCode = ltrim($codes[strtoupper($countryContext)] ?? $codes[config('phone-countries.default_country', 'DE')] ?? '+49', '+');
        } else {
            return trim($phoneNumber);
        }

        while ($groups && ltrim($groups[0], '0') === '') {
            array_shift($groups);
        }
        if ($groups) {
            $groups[0] = ltrim($groups[0], '0');
        }
        $national = implode('', $groups);
        if (strlen($national) < 4) {
            return trim($phoneNumber);
        }

        if (count($groups) >= 2 && strlen($groups[0]) <= 5 && ($countryCode !== '49' || strlen($groups[0]) >= 2)) {
            [$area, $subscriber] = [$groups[0], implode('', array_slice($groups, 1))];
        } elseif ($countryCode === '49') {
            $area       = substr($national, 0, self::germanAreaCodeLength($national));
            $subscriber = substr($national, strlen($area));
        } else {
            return "+$countryCode $national";
        }
        return "+$countryCode $area $subscriber";
    }
    public static function isNormalized(string $phoneNumber): bool {
        return (bool)preg_match('/^\+[1-9]\d{0,3}( [1-9]\d*)( \d+)?$/', $phoneNumber);
    }
    private static function isBareCountryCode(array $groups): bool {
        return count($groups) >= 3
            && self::countryCodePrefix($groups[0]) === $groups[0]
            && strlen(implode('', array_slice($groups, 1))) >= 6;
    }
    private static function countryCodePrefix(string $digits): ?string {
        $codes = array_map(fn ($_) => ltrim($_, '+'), config('phone-countries.country_codes', []));
        usort($codes, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($codes as $code) {
            if (str_starts_with($digits, $code)) {
                return $code;
            }
        }
        return null;
    }
    private static function germanAreaCodeLength(string $national): int {
        return match (true) {
            (bool)preg_match('/^(30|40|69|89)/', $national)                                           => 2,
            (bool)preg_match('/^(1[5-7]|[2-9]\d1|20\d|3[3-9]5|340|32\d|800|900|180|700)/', $national) => 3,
            default                                                                                   => 4,
        };
    }
}
