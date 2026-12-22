<?php

namespace App\Enums;

enum SuppressionReason: string {
    case CeaseAndDesist = 'cease_and_desist';
    case Objection      = 'objection';
    case Unsubscribe    = 'unsubscribe';
    case Internal       = 'internal';

    public function label(): string {
        return match ($this) {
            self::CeaseAndDesist => 'Unterlassungserklärung',
            self::Objection      => 'Widerspruch des Empfängers',
            self::Unsubscribe    => 'Abmeldung',
            self::Internal       => 'intern',
        };
    }
}
