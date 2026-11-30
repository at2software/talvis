<?php

namespace App\Enums;

enum CommandRun: string {
    case Direct  = 'direct';
    case Confirm = 'confirm';
    case Never   = 'never';
}
