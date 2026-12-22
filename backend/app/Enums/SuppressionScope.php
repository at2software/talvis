<?php

namespace App\Enums;

enum SuppressionScope: string {
    case All   = 'all';
    case Email = 'email';

    public function covers(?TouchpointChannel $channel): bool {
        return $this === self::All || $channel === TouchpointChannel::Email;
    }
    public function label(): string {
        return match ($this) {
            self::All   => 'alle Werbekanäle',
            self::Email => 'nur Werbung per E-Mail',
        };
    }
}
