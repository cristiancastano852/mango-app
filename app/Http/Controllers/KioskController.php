<?php

namespace App\Http\Controllers;

use App\Domain\Employee\Actions\CreateEmployeePayrollCharge;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Domain\Shared\Scopes\CompanyScope;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\TimeTracking\Actions\ClockIn;
use App\Domain\TimeTracking\Actions\ClockOut;
use App\Domain\TimeTracking\Actions\EndBreak;
use App\Domain\TimeTracking\Actions\StartBreak;
use App\Domain\TimeTracking\Models\BreakType;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Http\Requests\KioskLookupRequest;
use App\Http\Requests\StoreKioskPayrollChargeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class KioskController extends Controller
{
    private const KIOSK_IDENTITY_TTL_SECONDS = 60;

    private const KIOSK_IDENTITY_KEYS = [
        'kiosk_employee_id',
        'kiosk_company_id',
        'kiosk_verified_at',
        'kiosk_payroll_charge_submission_uuid',
    ];

    public function __construct(private TenantContext $tenant) {}

    public function index(): Response
    {
        $company = $this->tenant->get();
        $kioskEmployee = null;
        $todayEntry = null;
        $breakTypes = collect();
        $kioskAction = session()->pull('kiosk_action');
        $kioskError = session()->pull('kiosk_error');

        $employeeId = session('kiosk_employee_id');
        $companyId = session('kiosk_company_id');

        if ($employeeId && $companyId === $company->id && $this->hasValidKioskIdentity()) {
            $employee = Employee::withoutGlobalScopes()
                ->where('id', $employeeId)
                ->where('company_id', $company->id)
                ->with('user')
                ->first();

            if ($employee?->user->is_active) {
                $kioskEmployee = ['id' => $employee->id, 'name' => $employee->user->name];

                $todayEntry = TimeEntry::withoutGlobalScopes([CompanyScope::class])
                    ->where('employee_id', $employee->id)
                    ->where('date', now()->toDateString())
                    ->with(['breaks.breakType'])
                    ->first();

                $breakTypes = BreakType::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('is_active', true)
                    ->get();
            } else {
                $this->clearKioskIdentity();
            }
        } elseif ($employeeId || $companyId) {
            $this->clearKioskIdentity();
        }

        return Inertia::render('Kiosk/Index', [
            'company' => ['name' => $company->name, 'slug' => $company->slug],
            'kioskEmployee' => $kioskEmployee,
            'todayEntry' => $todayEntry,
            'breakTypes' => $breakTypes,
            'kioskAction' => $kioskAction,
            'kioskError' => $kioskError,
            'payrollChargeIntent' => $kioskEmployee ? [
                'submissionUuid' => session('kiosk_payroll_charge_submission_uuid'),
                'expiresAt' => now()
                    ->setTimestamp((int) session('kiosk_verified_at') + self::KIOSK_IDENTITY_TTL_SECONDS)
                    ->toIso8601String(),
            ] : null,
            'payrollChargeMaxAmount' => (int) config('payroll.kiosk_charge_max_amount'),
        ]);
    }

    public function lookup(KioskLookupRequest $request): RedirectResponse
    {
        $company = $this->tenant->get();

        $employee = Employee::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->where('document_number', $request->document_number)
            ->with('user')
            ->first();

        if (! $employee) {
            return back()->withErrors(['document_number' => __('messages.kiosk_employee_not_found')]);
        }

        session([
            'kiosk_employee_id' => $employee->id,
            'kiosk_company_id' => $company->id,
            'kiosk_verified_at' => now()->timestamp,
            'kiosk_payroll_charge_submission_uuid' => (string) Str::uuid(),
        ]);

        return redirect()->route('kiosk.index');
    }

    public function clockIn(Request $request, ClockIn $action): RedirectResponse
    {
        $employee = $this->resolveKioskEmployee();

        try {
            $action->execute($employee);
        } catch (ValidationException) {
            $this->clearKioskIdentity();

            return redirect()->route('kiosk.index');
        }

        $this->clearKioskIdentity();
        session(['kiosk_action' => [
            'type' => 'clock_in',
            'time' => now()->format('g:i a'),
            'name' => $employee->user->name,
        ]]);

        return redirect()->route('kiosk.index');
    }

    public function clockOut(Request $request, ClockOut $action): RedirectResponse
    {
        $employee = $this->resolveKioskEmployee();

        $entry = TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employee->id)
            ->where('date', now()->toDateString())
            ->firstOrFail();

        try {
            $action->execute($entry);
        } catch (ValidationException) {
            $this->clearKioskIdentity();

            return redirect()->route('kiosk.index');
        }

        $this->clearKioskIdentity();
        session(['kiosk_action' => [
            'type' => 'clock_out',
            'time' => now()->format('g:i a'),
            'name' => $employee->user->name,
        ]]);

        return redirect()->route('kiosk.index');
    }

    public function startBreak(Request $request, StartBreak $action): RedirectResponse
    {
        $company = $this->tenant->get();

        $request->validate([
            'break_type_id' => [
                'required',
                Rule::exists('break_types', 'id')->where('company_id', $company->id)->where('is_active', true),
            ],
        ]);

        $employee = $this->resolveKioskEmployee();

        $entry = TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employee->id)
            ->where('date', now()->toDateString())
            ->firstOrFail();

        try {
            $action->execute($entry, $request->input('break_type_id'));
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? __('messages.kiosk_break_not_started');

            return redirect()->route('kiosk.index')->with('kiosk_error', $message);
        }

        $this->clearKioskIdentity();
        session(['kiosk_action' => [
            'type' => 'break_start',
            'time' => now()->format('g:i a'),
            'name' => $employee->user->name,
        ]]);

        return redirect()->route('kiosk.index');
    }

    public function endBreak(Request $request, EndBreak $action): RedirectResponse
    {
        $employee = $this->resolveKioskEmployee();

        $entry = TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employee->id)
            ->where('date', now()->toDateString())
            ->firstOrFail();

        $activeBreak = $entry->breaks()->whereNull('ended_at')->firstOrFail();

        try {
            $action->execute($activeBreak);
        } catch (ValidationException) {
            $this->clearKioskIdentity();

            return redirect()->route('kiosk.index');
        }

        $this->clearKioskIdentity();
        session(['kiosk_action' => [
            'type' => 'break_end',
            'time' => now()->format('g:i a'),
            'name' => $employee->user->name,
        ]]);

        return redirect()->route('kiosk.index');
    }

    public function storePayrollCharge(StoreKioskPayrollChargeRequest $request, CreateEmployeePayrollCharge $action): RedirectResponse
    {
        $company = $this->tenant->get();
        $data = $request->validated();
        $existing = EmployeePayrollCharge::withoutGlobalScopes()
            ->where('submission_uuid', $data['submission_uuid'])
            ->first();
        $employee = null;

        if (! $existing) {
            if (! $this->hasValidKioskIdentity()
                || ! hash_equals((string) session('kiosk_payroll_charge_submission_uuid'), $data['submission_uuid'])) {
                $this->clearKioskIdentity();

                return redirect()->route('kiosk.index')->with(
                    'kiosk_error',
                    __('messages.kiosk_charge_identity_expired'),
                );
            }

            $employee = $this->resolveKioskEmployee();
        } elseif ($this->hasValidKioskIdentity()
            && hash_equals((string) session('kiosk_payroll_charge_submission_uuid'), $data['submission_uuid'])) {
            $employee = $this->resolveKioskEmployee();
        }

        $charge = $action->execute($company, $employee, $data);
        $name = $employee?->user->name ?? $charge->employee->user->name;

        $this->clearKioskIdentity();
        session(['kiosk_action' => [
            'type' => 'payroll_charge',
            'category' => $charge->category->value,
            'amount' => (float) $charge->amount,
            'name' => $name,
        ]]);

        return redirect()->route('kiosk.index');
    }

    public function reset(): RedirectResponse
    {
        $this->clearKioskIdentity();
        session()->forget(['kiosk_action', 'kiosk_error']);

        return redirect()->route('kiosk.index');
    }

    private function resolveKioskEmployee(): Employee
    {
        $employeeId = session('kiosk_employee_id');
        $companyId = session('kiosk_company_id');
        $tenantId = $this->tenant->get()->id;

        if (! $employeeId || $companyId !== $tenantId || ! $this->hasValidKioskIdentity()) {
            $this->clearKioskIdentity();
            abort(403);
        }

        $employee = Employee::withoutGlobalScopes()
            ->where('id', $employeeId)
            ->where('company_id', $tenantId)
            ->with('user')
            ->first();

        if (! $employee?->user->is_active) {
            $this->clearKioskIdentity();
            abort(403);
        }

        return $employee;
    }

    private function hasValidKioskIdentity(): bool
    {
        $verifiedAt = session('kiosk_verified_at');
        $submissionUuid = session('kiosk_payroll_charge_submission_uuid');
        $companyId = session('kiosk_company_id');
        $tenantId = $this->tenant->id();

        if (! is_numeric($verifiedAt) || ! is_string($submissionUuid) || $companyId !== $tenantId) {
            return false;
        }

        $age = now()->timestamp - (int) $verifiedAt;

        return $age >= 0 && $age <= self::KIOSK_IDENTITY_TTL_SECONDS;
    }

    private function clearKioskIdentity(): void
    {
        session()->forget(self::KIOSK_IDENTITY_KEYS);
    }
}
