<?php

namespace App\Http\Controllers;

use App\Domain\Employee\Actions\VoidEmployeePayrollCharge;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Http\Requests\Employee\VoidEmployeePayrollChargeRequest;
use Illuminate\Http\RedirectResponse;

class EmployeePayrollChargeController extends Controller
{
    public function voidCharge(
        VoidEmployeePayrollChargeRequest $request,
        Employee $employee,
        EmployeePayrollCharge $payrollCharge,
        VoidEmployeePayrollCharge $action,
    ): RedirectResponse {
        $action->execute($payrollCharge, $request->user(), $request->validated('reason'));

        return back()->with('success', __('messages.payroll_charge_voided'));
    }
}
