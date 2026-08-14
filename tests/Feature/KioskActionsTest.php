<?php

namespace Tests\Feature;

use App\Domain\Company\Models\Company;
use App\Domain\Employee\Models\Employee;
use App\Domain\TimeTracking\Models\BreakType;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KioskActionsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    private BreakType $breakType;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.base_domain' => 'mango-app.test']);

        Role::create(['name' => 'employee']);

        $this->company = Company::create([
            'name' => 'Test Company',
            'slug' => 'test-company',
        ]);

        $user = User::factory()->create([
            'company_id' => $this->company->id,
            'is_active' => true,
        ]);
        $user->assignRole('employee');

        $this->employee = Employee::create([
            'user_id' => $user->id,
            'company_id' => $this->company->id,
            'document_number' => '123456789',
        ]);

        $this->breakType = BreakType::create([
            'company_id' => $this->company->id,
            'name' => 'Almuerzo',
            'slug' => 'almuerzo',
            'is_active' => true,
        ]);
    }

    private function tenantUrl(string $routeName, array $parameters = []): string
    {
        $host = $this->company->slug.'.'.config('tenancy.base_domain');

        return 'http://'.$host.route($routeName, $parameters, false);
    }

    private function withKioskSession(array $extra = []): static
    {
        return $this->withSession(array_merge([
            'kiosk_employee_id' => $this->employee->id,
            'kiosk_company_id' => $this->company->id,
            'kiosk_verified_at' => now()->timestamp,
            'kiosk_payroll_charge_submission_uuid' => (string) Str::uuid(),
        ], $extra));
    }

    public function test_clock_in_registers_entry_and_redirects(): void
    {
        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.clock-in'));

        $response->assertRedirect(route('kiosk.index'));

        $this->assertDatabaseHas('time_entries', [
            'employee_id' => $this->employee->id,
            'date' => now()->toDateString(),
        ]);
    }

    public function test_clock_in_clears_kiosk_session(): void
    {
        $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.clock-in'));

        $this->assertNull(session('kiosk_employee_id'));
        $this->assertNull(session('kiosk_verified_at'));
        $this->assertNull(session('kiosk_payroll_charge_submission_uuid'));
    }

    public function test_clock_out_registers_exit_and_redirects(): void
    {
        TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHours(4),
            'status' => 'clocked_in',
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.clock-out'));

        $response->assertRedirect(route('kiosk.index'));

        $this->assertDatabaseHas('time_entries', [
            'employee_id' => $this->employee->id,
            'status' => 'calculated',
        ]);
    }

    public function test_start_break_registers_break(): void
    {
        TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHour(),
            'status' => 'clocked_in',
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.break.start'), [
                'break_type_id' => $this->breakType->id,
            ]);

        $response->assertRedirect(route('kiosk.index'));

        $this->assertDatabaseHas('breaks', [
            'employee_id' => $this->employee->id,
            'break_type_id' => $this->breakType->id,
        ]);
    }

    public function test_end_break_closes_active_break(): void
    {
        $entry = TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHours(2),
            'status' => 'on_break',
        ]);

        $entry->breaks()->create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'break_type_id' => $this->breakType->id,
            'started_at' => now()->subMinutes(15),
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.break.end'));

        $response->assertRedirect(route('kiosk.index'));

        $this->assertDatabaseHas('breaks', [
            'employee_id' => $this->employee->id,
            'break_type_id' => $this->breakType->id,
            'duration_minutes' => 15,
        ]);
        $this->assertNotNull(
            \App\Domain\TimeTracking\Models\BreakEntry::where('employee_id', $this->employee->id)->first()->ended_at
        );
    }

    public function test_start_break_at_daily_limit_keeps_session_and_returns_error(): void
    {
        $limited = BreakType::create([
            'company_id' => $this->company->id,
            'name' => 'Almuerzo único',
            'slug' => 'almuerzo-unico',
            'is_active' => true,
            'max_per_day' => 1,
        ]);

        $entry = TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHours(3),
            'status' => 'clocked_in',
        ]);

        $entry->breaks()->create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'break_type_id' => $limited->id,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
            'duration_minutes' => 60,
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.break.start'), [
                'break_type_id' => $limited->id,
            ]);

        $response->assertRedirect(route('kiosk.index'));
        $response->assertSessionHas('kiosk_error');

        $this->assertEquals($this->employee->id, session('kiosk_employee_id'));
        $this->assertEquals(1, $entry->breaks()->where('break_type_id', $limited->id)->count());
    }

    public function test_action_without_kiosk_session_returns_403(): void
    {
        $response = $this->post($this->tenantUrl('kiosk.clock-in'));

        $response->assertForbidden();
    }

    public function test_action_with_session_from_different_company_returns_403(): void
    {
        $otherCompany = Company::create(['name' => 'Other', 'slug' => 'other-co']);

        $response = $this->withSession([
            'kiosk_employee_id' => $this->employee->id,
            'kiosk_company_id' => $otherCompany->id,
        ])->post($this->tenantUrl('kiosk.clock-in'));

        $response->assertForbidden();
    }

    public function test_start_break_rejects_break_type_from_another_company(): void
    {
        TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHour(),
            'status' => 'clocked_in',
        ]);

        $otherCompany = Company::create(['name' => 'Other', 'slug' => 'other-co']);
        $foreignBreakType = BreakType::create([
            'company_id' => $otherCompany->id,
            'name' => 'Almuerzo',
            'slug' => 'almuerzo',
            'is_active' => true,
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.break.start'), [
                'break_type_id' => $foreignBreakType->id,
            ]);

        $response->assertSessionHasErrors('break_type_id');
        $this->assertDatabaseMissing('breaks', ['employee_id' => $this->employee->id]);
    }

    public function test_start_break_rejects_inactive_break_type(): void
    {
        TimeEntry::create([
            'employee_id' => $this->employee->id,
            'company_id' => $this->company->id,
            'date' => now()->toDateString(),
            'clock_in' => now()->subHour(),
            'status' => 'clocked_in',
        ]);

        $inactiveBreakType = BreakType::create([
            'company_id' => $this->company->id,
            'name' => 'Inactivo',
            'slug' => 'inactivo',
            'is_active' => false,
        ]);

        $response = $this->withKioskSession()
            ->post($this->tenantUrl('kiosk.break.start'), [
                'break_type_id' => $inactiveBreakType->id,
            ]);

        $response->assertSessionHasErrors('break_type_id');
        $this->assertDatabaseMissing('breaks', ['employee_id' => $this->employee->id]);
    }
}
