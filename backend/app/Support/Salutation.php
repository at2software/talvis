<?php

namespace App\Support;

use App\Models\CompanyContact;

class Salutation {
    private const NAME_TOKENS = 'salutation|fullSalutation|firstName|middleName|familyName|prefix|suffix';
    private const GREETINGS   = 'Sehr geehrte|Liebe|Hallo|Guten Tag|Dear|Hello|Hi';
    private const SPACE       = '(?:\s|&nbsp;|&\#160;|\x{00A0})*';

    public static function line(?CompanyContact $contact, string $lang, string $formality): string {
        $key = 'pdf.greeting.'.($formality === 'informal' ? 'informal' : 'formal').'.';
        $n   = $contact ? array_map('trim', $contact->salutationReplacements()) : [];
        if (($n['firstName'] ?? '') === '' && ($n['familyName'] ?? '') === '') {
            return __($key.'none', [], $lang);
        }
        $gender   = in_array($contact->gender, ['M', 'F'], true) ? $contact->gender : null;
        $informal = $formality === 'informal';
        if ($gender === null || ($informal ? $n['firstName'] : $n['familyName']) === '') {
            $name = $informal && $n['firstName'] !== '' ? [$n['firstName']] : [$n['prefix'], $n['firstName'], $n['familyName']];
            return __($key.'unknown', ['name' => self::join($name)], $lang);
        }
        return __($key.$gender, ['name' => $informal ? $n['firstName'] : self::join([$n['prefix'], $n['familyName']])], $lang);
    }
    public static function apply(string $template, ?CompanyContact $contact, string $lang, string $formality): string {
        $line     = self::line($contact, $lang, $formality);
        $greeting = '/(?:'.self::GREETINGS.')(?:\[r\])?(?:'.self::SPACE.'\[(?:'.self::NAME_TOKENS.')\])+/u';
        $template = preg_replace_callback($greeting, fn ($_) => self::canFill($_[0], $contact) ? $_[0] : $line, $template);
        return str_replace('[salutationLine]', $line, $template);
    }
    private static function canFill(string $greeting, ?CompanyContact $contact): bool {
        if (! $contact) {
            return false;
        }
        $isGendered = preg_match('/\[(r|salutation|fullSalutation)\]/', $greeting) === 1;
        if ($isGendered && ! in_array($contact->gender, ['M', 'F'], true)) {
            return false;
        }
        preg_match_all('/\[('.self::NAME_TOKENS.')\]/', $greeting, $tokens);
        $names = array_intersect_key($contact->salutationReplacements(), array_flip(array_diff($tokens[1], ['salutation'])));
        return $names === [] || trim(implode('', $names)) !== '';
    }
    public static function emptyReplacements(): array {
        return ['r' => ''] + array_fill_keys(explode('|', self::NAME_TOKENS), '');
    }
    private static function join(array $parts): string {
        return implode(' ', array_filter($parts, fn ($_) => $_ !== ''));
    }
}
