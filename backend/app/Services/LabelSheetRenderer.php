<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;

class LabelSheetRenderer {
    private const PADDING_MM      = 4;
    private const MAX_FONT_PT     = 10;
    private const MIN_FONT_PT     = 6;
    private const LINE_HEIGHT     = 1.2;
    private const MM_PER_PT       = 0.3528;
    private const AVG_CHAR_EM     = 0.52;

    public static function sheets(): array {
        return config('label-sheets');
    }

    /**
     * @param array<string, float|int> $sheet
     * @param string[][] $labels
     */
    public function render(array $sheet, array $labels, int $start = 1, bool $outline = false, float $offsetX = 0, float $offsetY = 0): string {
        $perPage = $sheet['cols'] * $sheet['rows'];
        $slots   = [...array_fill(0, max(0, min($start, $perPage) - 1), []), ...$labels];
        $pages   = [];
        foreach (array_chunk($slots, $perPage) as $chunk) {
            $page = [];
            for ($i = 0; $i < $perPage; $i++) {
                $lines = $chunk[$i] ?? [];
                if (! $lines && ! $outline) {
                    continue;
                }
                $page[] = [
                    'left'  => round($sheet['left'] + ($i % $sheet['cols']) * $sheet['h_pitch'] + $offsetX, 2),
                    'top'   => round($sheet['top'] + intdiv($i, $sheet['cols']) * $sheet['v_pitch'] + $offsetY, 2),
                    'lines' => $lines,
                    ...$this->textMetrics($sheet, $lines),
                ];
            }
            $pages[] = $page;
        }
        $html = view('ContactListLabels', [
            'pages'   => $pages ?: [[]],
            'sheet'   => $sheet,
            'outline' => $outline,
            'padding' => self::PADDING_MM,
        ])->render();
        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    private function textMetrics(array $sheet, array $lines): array {
        $lineCount = count($lines);
        $longest   = max(1, ...array_map('mb_strlen', $lines ?: ['']));
        $byHeight  = $lineCount ? ($sheet['height'] - 2 * self::PADDING_MM) / ($lineCount * self::LINE_HEIGHT * self::MM_PER_PT) : self::MAX_FONT_PT;
        $byWidth   = ($sheet['width'] - 2 * self::PADDING_MM) / ($longest * self::AVG_CHAR_EM * self::MM_PER_PT);
        $fontSize  = min(self::MAX_FONT_PT, $byHeight, $byWidth);
        $fontSize  = max(self::MIN_FONT_PT, floor($fontSize * 2) / 2);
        $textH     = $lineCount * self::LINE_HEIGHT * $fontSize * self::MM_PER_PT;
        return [
            'font_size' => $fontSize,
            'text_top'  => round(max(1, ($sheet['height'] - $textH) / 2), 2),
        ];
    }
}
