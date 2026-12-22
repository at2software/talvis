<?php

namespace App\Enums;

enum SuppressionTarget: string {
    case Email   = 'email';
    case Domain  = 'domain';
    case Company = 'company';
}
