<?php

namespace App\Domain\Employee\Actions;

use App\Domain\Company\Models\Company;
use App\Domain\Employee\Enums\PayrollChargeSource;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateEmployeePayrollCharge
{
    /**
     * @param  array{category: string, amount: int, description: ?string, submission_uuid: string}  $data
     */
    public function execute(Company $company, ?Employee $employee, array $data): EmployeePayrollCharge
    {
        $existing = EmployeePayrollCharge::withoutGlobalScopes()
            ->where('submission_uuid', $data['submission_uuid'])
            ->first();

        if ($existing) {
            return $this->validateReplay($existing, $company, $employee, $data);
        }

        if (! $employee || (int) $employee->company_id !== (int) $company->id || ! $employee->user->is_active) {
            throw ValidationException::withMessages([
                'submission_uuid' => __('messages.kiosk_charge_identity_expired'),
            ]);
        }

        $occurredAt = now();
        $attributes = [
            'public_uuid' => (string) Str::uuid(),
            'submission_uuid' => $data['submission_uuid'],
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'category' => $data['category'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'business_date' => $occurredAt->setTimezone($company->timezone ?: config('app.timezone'))->toDateString(),
            'occurred_at' => $occurredAt,
            'source' => PayrollChargeSource::Kiosk,
            'status' => PayrollChargeStatus::Active,
        ];

        try {
            return EmployeePayrollCharge::query()->create($attributes);
        } catch (QueryException $exception) {
            $existing = EmployeePayrollCharge::withoutGlobalScopes()
                ->where('submission_uuid', $data['submission_uuid'])
                ->first();

            if (! $existing) {
                throw $exception;
            }

            return $this->validateReplay($existing, $company, $employee, $data);
        }
    }

    /**
     * @param  array{category: string, amount: int, description: ?string, submission_uuid: string}  $data
     */
    private function validateReplay(EmployeePayrollCharge $charge, Company $company, ?Employee $employee, array $data): EmployeePayrollCharge
    {
        $matches = (int) $charge->company_id === (int) $company->id
            && ($employee === null || (int) $charge->employee_id === (int) $employee->id)
            && $charge->category->value === $data['category']
            && (float) $charge->amount === (float) $data['amount']
            && $charge->description === $data['description'];

        if (! $matches) {
            throw ValidationException::withMessages([
                'submission_uuid' => __('messages.kiosk_charge_submission_conflict'),
            ]);
        }

        return $charge;
    }
}
