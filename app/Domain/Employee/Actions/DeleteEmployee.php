<?php

namespace App\Domain\Employee\Actions;

use App\Domain\Employee\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteEmployee
{
    public function execute(Employee $employee): void
    {
        if ($employee->payrollCharges()->exists()) {
            throw ValidationException::withMessages([
                'employee' => __('messages.employee_has_payroll_charges'),
            ]);
        }

        DB::transaction(function () use ($employee) {
            $employee->user->update(['is_active' => false]);
            $employee->delete();
        });
    }
}
