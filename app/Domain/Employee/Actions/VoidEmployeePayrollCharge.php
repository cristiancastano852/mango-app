<?php

namespace App\Domain\Employee\Actions;

use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class VoidEmployeePayrollCharge
{
    public function execute(EmployeePayrollCharge $charge, User $actor, string $reason): EmployeePayrollCharge
    {
        return DB::transaction(function () use ($charge, $actor, $reason): EmployeePayrollCharge {
            $lockedCharge = EmployeePayrollCharge::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($charge->id);

            if ($lockedCharge->status === PayrollChargeStatus::Voided) {
                return $lockedCharge;
            }

            $lockedCharge->update([
                'status' => PayrollChargeStatus::Voided,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ]);

            return $lockedCharge->refresh();
        });
    }
}
