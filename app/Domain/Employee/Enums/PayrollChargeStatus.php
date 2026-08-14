<?php

namespace App\Domain\Employee\Enums;

enum PayrollChargeStatus: string
{
    case Active = 'Active';
    case Voided = 'Voided';
}
