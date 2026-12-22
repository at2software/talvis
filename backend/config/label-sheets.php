<?php

$grid = fn (string $name, int $cols, int $rows, float $width, float $height, ?float $top = null, ?float $left = null, ?float $hPitch = null, ?float $vPitch = null) => [
    'name'    => $name,
    'cols'    => $cols,
    'rows'    => $rows,
    'width'   => $width,
    'height'  => $height,
    'top'     => $top ?? round((297 - $rows * ($vPitch ?? $height)) / 2, 2),
    'left'    => $left ?? round((210 - $cols * ($hPitch ?? $width)) / 2, 2),
    'h_pitch' => $hPitch ?? $width,
    'v_pitch' => $vPitch ?? $height,
];

return [
    'zweckform-3475'  => $grid('Avery Zweckform 3475 / HERMA 4453 · 70 × 36 mm', 3, 8, 70, 36),
    'zweckform-3474'  => $grid('Avery Zweckform 3474 · 70 × 37 mm', 3, 8, 70, 37),
    'zweckform-3422'  => $grid('Avery Zweckform 3422 · 70 × 35 mm', 3, 8, 70, 35),
    'zweckform-3653'  => $grid('Avery Zweckform 3653 · 105 × 42,3 mm', 2, 7, 105, 42.3),
    'zweckform-3424'  => $grid('Avery Zweckform 3424 · 105 × 48 mm', 2, 6, 105, 48),
    'zweckform-3425'  => $grid('Avery Zweckform 3425 · 105 × 57 mm', 2, 5, 105, 57),
    'zweckform-l7163' => $grid('Avery Zweckform L7163 · 99,1 × 38,1 mm', 2, 7, 99.1, 38.1, 15.15, 4.65, 101.6, 38.1),
    'zweckform-l7160' => $grid('Avery Zweckform L7160 · 63,5 × 38,1 mm', 3, 7, 63.5, 38.1, 15.15, 7.21, 66.04, 38.1),
    'herma-4461'      => $grid('HERMA 4461 · 52,5 × 29,7 mm', 4, 10, 52.5, 29.7),
];
