<?php

namespace App\Domain\Employee\Enums;

enum PayrollChargeCategory: string
{
    case ProductPurchase = 'ProductPurchase';
    case Loan = 'Loan';
}
