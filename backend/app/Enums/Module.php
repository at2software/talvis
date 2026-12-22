<?php

namespace App\Enums;

use App\Models\Param;

enum Module: string {
    case Marketing      = 'marketing';
    case Products       = 'products';
    case Hr             = 'hr';
    case Vacation       = 'vacation';
    case TravelExpenses = 'travel_expenses';
    case Calendar       = 'calendar';
    case Sentinels      = 'sentinels';

    public function enabled(): bool {
        return ! in_array($this->value, self::disabled(), true);
    }

    /**
     * @return string[]
     */
    public static function disabled(): array {
        $disabled = json_decode((string)Param::get('MODULES_DISABLED')->value, true);
        return is_array($disabled) ? $disabled : [];
    }
}
