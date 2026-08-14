<?php

namespace Tests\Feature;

use App\Domain\Company\Models\Company;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeePayrollChargeControllerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    private EmployeePayrollCharge $charge;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin']);
        Role::create(['name' => 'super-admin']);
        Role::create(['name' => 'employee']);

        $this->company = Company::create(['name' => 'Fonda Test', 'slug' => 'fonda-test']);
        $this->employee = Employee::factory()->create(['company_id' => $this->company->id]);
        $this->charge = EmployeePayrollCharge::factory()->forEmployee($this->employee)->active()->create();
    }

    private function adminFor(Company $company): User
    {
        $admin = User::factory()->create(['company_id' => $company->id]);
        $admin->assignRole('admin');

        return $admin;
    }

    private function voidUrl(?Employee $employee = null, ?EmployeePayrollCharge $charge = null): string
    {
        return route('employees.payroll-charges.void', [
            ($employee ?? $this->employee)->id,
            ($charge ?? $this->charge)->public_uuid,
        ]);
    }

    public function test_admin_can_void_a_charge_from_own_company(): void
    {
        $admin = $this->adminFor($this->company);
        $immutableFields = ['amount', 'category', 'company_id', 'employee_id', 'business_date'];
        $original = collect($immutableFields)
            ->mapWithKeys(fn (string $field): array => [$field => $this->charge->getRawOriginal($field)])
            ->all();

        $response = $this->actingAs($admin)->patch($this->voidUrl(), [
            'reason' => 'Registro duplicado',
        ]);

        $response->assertRedirect();
        $this->charge->refresh();
        $this->assertSame(PayrollChargeStatus::Voided, $this->charge->status);
        $this->assertSame($admin->id, $this->charge->voided_by);
        $this->assertSame('Registro duplicado', $this->charge->void_reason);
        $this->assertNotNull($this->charge->voided_at);
        foreach ($original as $field => $value) {
            $this->assertSame($value, $this->charge->getRawOriginal($field));
        }
    }

    public function test_reason_is_required_and_limited(): void
    {
        $admin = $this->adminFor($this->company);

        $this->actingAs($admin)->patch($this->voidUrl(), ['reason' => '   '])
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin)->patch($this->voidUrl(), ['reason' => str_repeat('a', 256)])
            ->assertSessionHasErrors('reason');

        $this->assertSame(PayrollChargeStatus::Active, $this->charge->refresh()->status);
    }

    public function test_employee_cannot_void_a_charge(): void
    {
        $this->employee->user->assignRole('employee');

        $this->actingAs($this->employee->user)
            ->patch($this->voidUrl(), ['reason' => 'No autorizado'])
            ->assertForbidden();

        $this->assertSame(PayrollChargeStatus::Active, $this->charge->refresh()->status);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->patch($this->voidUrl(), ['reason' => 'No autorizado'])
            ->assertRedirect(route('login'));
    }

    public function test_admin_cannot_void_cross_company_charge(): void
    {
        $otherCompany = Company::create(['name' => 'Other', 'slug' => 'other']);
        $otherEmployee = Employee::factory()->create(['company_id' => $otherCompany->id]);
        $otherCharge = EmployeePayrollCharge::factory()->forEmployee($otherEmployee)->create();

        $this->actingAs($this->adminFor($this->company))
            ->patch($this->voidUrl($otherEmployee, $otherCharge), ['reason' => 'No autorizado'])
            ->assertNotFound();

        $this->assertSame(PayrollChargeStatus::Active, $otherCharge->refresh()->status);
    }

    public function test_super_admin_can_void_any_company_charge(): void
    {
        $superAdmin = User::factory()->create(['company_id' => null]);
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin)
            ->patch($this->voidUrl(), ['reason' => 'Corrección global'])
            ->assertRedirect();

        $this->assertSame(PayrollChargeStatus::Voided, $this->charge->refresh()->status);
        $this->assertSame($superAdmin->id, $this->charge->voided_by);
    }

    public function test_repeated_void_preserves_original_audit_fields(): void
    {
        $firstAdmin = $this->adminFor($this->company);
        $secondAdmin = $this->adminFor($this->company);
        $this->actingAs($firstAdmin)
            ->patch($this->voidUrl(), ['reason' => 'Primer motivo'])
            ->assertRedirect();
        $this->charge->refresh();
        $firstVoid = collect(['voided_by', 'voided_at', 'void_reason'])
            ->mapWithKeys(fn (string $field): array => [$field => $this->charge->getRawOriginal($field)])
            ->all();

        $this->actingAs($secondAdmin)
            ->patch($this->voidUrl(), ['reason' => 'Segundo motivo'])
            ->assertRedirect();

        $this->charge->refresh();
        foreach ($firstVoid as $field => $value) {
            $this->assertSame($value, $this->charge->getRawOriginal($field));
        }
    }

    public function test_no_update_or_delete_routes_exist_for_charges(): void
    {
        $this->assertFalse(Route::has('employees.payroll-charges.update'));
        $this->assertFalse(Route::has('employees.payroll-charges.destroy'));

    }
}
