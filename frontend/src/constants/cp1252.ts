/**
 * Windows-1252 encoding. `TextEncoder` only speaks UTF-8, but some import formats insist on
 * CP1252 — the DHL Online-Frankierung CSV import is one of them, and reads a UTF-8 file as
 * mojibake ("Grüner Weg").
 *
 * 0x00–0x7F and 0xA0–0xFF match Unicode code points one to one; only 0x80–0x9F is a private
 * table. Anything outside CP1252 is stripped of its diacritics first and falls back to "?".
 */
const HIGH_RANGE: Record<string, number> = {
    '€': 0x80, '‚': 0x82, 'ƒ': 0x83, '„': 0x84, '…': 0x85, '†': 0x86,
    '‡': 0x87, 'ˆ': 0x88, '‰': 0x89, 'Š': 0x8a, '‹': 0x8b, 'Œ': 0x8c,
    'Ž': 0x8e, '‘': 0x91, '’': 0x92, '“': 0x93, '”': 0x94, '•': 0x95,
    '–': 0x96, '—': 0x97, '˜': 0x98, '™': 0x99, 'š': 0x9a, '›': 0x9b,
    'œ': 0x9c, 'ž': 0x9e, 'Ÿ': 0x9f,
};

// Letters that carry no combining mark and therefore survive the NFD pass unchanged.
const TRANSLITERATIONS: Record<string, string> = { 'Đ': 'D', 'đ': 'd', 'Ħ': 'H', 'ħ': 'h', 'Ł': 'L', 'ł': 'l', 'Ŋ': 'N', 'ŋ': 'n', 'Ŧ': 'T', 'ŧ': 't' };

const byteOf = (char: string): number | undefined => {
    const code = char.codePointAt(0)!;
    if (code <= 0x7f || (code >= 0xa0 && code <= 0xff)) return code;
    return HIGH_RANGE[char];
};

export function encodeCp1252(text: string): Uint8Array<ArrayBuffer> {
    const bytes: number[] = [];
    for (const char of text) {
        const direct = byteOf(char);
        if (direct !== undefined) {
            bytes.push(direct);
            continue;
        }
        const replacement = TRANSLITERATIONS[char] ?? char.normalize('NFD').replace(/\p{Diacritic}/gu, '');
        const mapped = [...replacement].map(byteOf).filter((_): _ is number => _ !== undefined);
        bytes.push(...(mapped.length ? mapped : [0x3f]));
    }
    return new Uint8Array(bytes);
}
