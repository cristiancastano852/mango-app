<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KioskLookupRequest extends FormRequest
{
    private const KIOSK_IDENTITY_KEYS = [
        'kiosk_employee_id',
        'kiosk_company_id',
        'kiosk_verified_at',
        'kiosk_payroll_charge_submission_uuid',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_number' => ['required', 'string', 'max:50'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->session()->forget(self::KIOSK_IDENTITY_KEYS);
    }
}
