<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;

readonly class ServicePeriod {
    private const DATE_FORMAT = 'd.m.Y';

    public CarbonImmutable $from;
    public CarbonImmutable $to;

    public function __construct(DateTimeInterface $from, ?DateTimeInterface $to = null) {
        $this->from = CarbonImmutable::instance($from)->startOfDay();
        $this->to   = CarbonImmutable::instance($to ?? $from)->startOfDay();
    }
    public static function fromRequest(Request $request): ?self {
        $dates = $request->validate([
            'service_from' => 'nullable|required_with:service_to|date_format:Y-m-d',
            'service_to'   => 'nullable|date_format:Y-m-d|after_or_equal:service_from',
        ]);
        if (empty($dates['service_from'])) {
            return null;
        }
        return new self(CarbonImmutable::parse($dates['service_from']), empty($dates['service_to']) ? null : CarbonImmutable::parse($dates['service_to']));
    }
    public static function today(): self {
        return new self(now());
    }
    public function isSingleDay(): bool {
        return $this->from->equalTo($this->to);
    }
    public function label(string $lang): string {
        return __($this->isSingleDay() ? 'pdf.service_date' : 'pdf.service_period', [], $lang);
    }
    public function format(): string {
        return $this->isSingleDay()
            ? $this->from->format(self::DATE_FORMAT)
            : $this->from->format(self::DATE_FORMAT).' – '.$this->to->format(self::DATE_FORMAT);
    }
}
