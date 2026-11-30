<?php

namespace App\Enums;

enum CommandGroup: string {
    case Recompute       = 'recompute';
    case Billing         = 'billing';
    case Sync            = 'sync';
    case MachineLearning = 'machine_learning';
    case Maintenance     = 'maintenance';
}
