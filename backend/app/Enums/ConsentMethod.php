<?php

namespace App\Enums;

enum ConsentMethod: string {
    case Phone    = 'phone';
    case Email    = 'email';
    case InPerson = 'in_person';
    case Written  = 'written';
    case Form     = 'form';
    case Other    = 'other';
}
