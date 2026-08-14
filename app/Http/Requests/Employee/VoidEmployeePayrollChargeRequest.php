<?php

namespace App\Http\Requests\Employee;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use Illuminate\Foundation\Http\FormRequest;

class VoidEmployeePayrollChargeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $employee = $this->route('employee');
        $charge = $this->route('payrollCharge');

        if (! $user || ! $employee instanceof Employee || ! $charge instanceof EmployeePayrollCharge) {
            return false;
        }

        if ((int) $charge->employee_id !== (int) $employee->id
            || (int) $charge->company_id !== (int) $employee->company_id) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($user->isCompanyAdmin() && (int) $user->company_id === (int) $charge->company_id);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => trim((string) $this->input('reason', '')),
        ]);
    }
}
