<?php

namespace App\Http\Requests;

use App\Domain\Employee\Enums\PayrollChargeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreKioskPayrollChargeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(PayrollChargeCategory::class)],
            'amount' => ['required', 'integer', 'min:1', 'max:'.config('payroll.kiosk_charge_max_amount')],
            'description' => ['nullable', 'string', 'max:255'],
            'submission_uuid' => ['required', 'uuid'],
            'company_id' => ['prohibited'],
            'employee_id' => ['prohibited'],
            'business_date' => ['prohibited'],
            'occurred_at' => ['prohibited'],
            'source' => ['prohibited'],
            'status' => ['prohibited'],
            'voided_by' => ['prohibited'],
            'voided_at' => ['prohibited'],
            'void_reason' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.integer' => __('messages.kiosk_charge_amount_integer'),
            'amount.min' => __('messages.kiosk_charge_amount_positive'),
            'amount.max' => __('messages.kiosk_charge_amount_max'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $description = trim((string) $this->input('description', ''));

        $this->merge([
            'description' => $description !== '' ? $description : null,
        ]);
    }
}
