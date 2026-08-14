<?php

namespace Tests\Feature;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\SurchargeRule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Domain\Organization\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $adminUser;

    private User $employeeUser;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'super-admin']);
        Role::create(['name' => 'admin']);
        Role::create(['name' => 'employee']);

        $this->company = Company::create([
            'name' => 'Test Company',
            'slug' => 'test-company',
        ]);

        $this->adminUser = User::factory()->create([
            'company_id' => $this->company->id,
        ]);
        $this->adminUser->assignRole('admin');

        $this->employeeUser = User::factory()->create([
            'company_id' => $this->company->id,
        ]);
        $this->employeeUser->assignRole('employee');

        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'company_id' => $this->company->id,
            'document_number' => '999999999',
        ]);
    }

    // --- Authorization: employees cannot access admin routes ---

    public function test_employee_cannot_access_employee_index(): void
    {
        $response = $this->actingAs($this->employeeUser)->get(route('employees.index'));

        $response->assertForbidden();
    }

    public function test_employee_cannot_access_employee_create(): void
    {
        $response = $this->actingAs($this->employeeUser)->get(route('employees.create'));

        $response->assertForbidden();
    }

    public function test_employee_cannot_store_employee(): void
    {
        $response = $this->actingAs($this->employeeUser)->post(route('employees.store'), [
            'name' => 'New Employee',
            'email' => 'new@test.com',
        ]);

        $response->assertForbidden();
    }

    public function test_employee_cannot_edit_employee(): void
    {
        $response = $this->actingAs($this->employeeUser)->get(route('employees.edit', $this->employee));

        $response->assertForbidden();
    }

    public function test_employee_cannot_update_employee(): void
    {
        $response = $this->actingAs($this->employeeUser)->put(route('employees.update', $this->employee), [
            'name' => 'Updated Name',
            'email' => $this->employeeUser->email,
        ]);

        $response->assertForbidden();
    }

    public function test_employee_cannot_delete_employee(): void
    {
        $response = $this->actingAs($this->employeeUser)->delete(route('employees.destroy', $this->employee));

        $response->assertForbidden();
    }

    // --- Admin access: admins can access employee routes ---

    public function test_admin_can_access_employee_index(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.index'));

        $response->assertOk();
    }

    public function test_index_rejects_invalid_status(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.index', ['status' => 'banned']));

        $response->assertSessionHasErrors(['status']);
    }

    public function test_index_rejects_search_exceeding_max_length(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.index', ['search' => str_repeat('a', 101)]));

        $response->assertSessionHasErrors(['search']);
    }

    public function test_index_rejects_department_from_another_company(): void
    {
        $otherCompany = Company::create(['name' => 'Other', 'slug' => 'other']);
        $otherDept = Department::withoutGlobalScopes()->create(['name' => 'Other Dept', 'company_id' => $otherCompany->id]);

        $response = $this->actingAs($this->adminUser)->get(route('employees.index', ['department' => $otherDept->id]));

        $response->assertSessionHasErrors(['department']);
    }

    public function test_index_accepts_valid_department_from_same_company(): void
    {
        $dept = Department::withoutGlobalScopes()->create(['name' => 'Engineering', 'company_id' => $this->company->id]);

        $response = $this->actingAs($this->adminUser)->get(route('employees.index', ['department' => $dept->id]));

        $response->assertOk();
    }

    public function test_super_admin_index_accepts_any_department(): void
    {
        $superAdmin = User::factory()->create(['company_id' => null]);
        $superAdmin->assignRole('super-admin');

        $otherCompany = Company::create(['name' => 'Other', 'slug' => 'other']);
        $dept = Department::withoutGlobalScopes()->create(['name' => 'Finance', 'company_id' => $otherCompany->id]);

        $response = $this->actingAs($superAdmin)->get(route('employees.index', ['department' => $dept->id]));

        $response->assertOk();
    }

    public function test_admin_can_access_employee_create(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.create'));

        $response->assertOk();
    }

    public function test_employee_create_exposes_company_salary_defaults(): void
    {
        SurchargeRule::query()->where('company_id', $this->company->id)->update([
            'default_monthly_salary' => 1500000,
            'default_hourly_rate' => 6250,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('employees.create'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Employees/Create')
            ->where('defaultMonthlySalary', '1500000.00')
            ->where('defaultHourlyRate', '6250.00')
        );
    }

    public function test_admin_can_store_employee(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'New Employee',
            'email' => 'new@test.com',
            'document_number' => '100000001',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'new@test.com']);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'new@test.com'))->first();
        $response->assertRedirect(route('employees.show', $employee));
    }

    public function test_admin_can_store_monthly_salary_employee(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Monthly Employee',
            'email' => 'monthly@test.com',
            'document_number' => '100000010',
            'salary_type' => 'monthly',
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
        ]);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'monthly@test.com'))->first();
        $response->assertRedirect(route('employees.show', $employee));

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'salary_type' => 'monthly',
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
        ]);
    }

    public function test_monthly_employee_requires_base_salary(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Missing Base',
            'email' => 'missingbase@test.com',
            'document_number' => '100000011',
            'salary_type' => 'monthly',
        ]);

        $response->assertSessionHasErrors(['monthly_base_salary']);
        $this->assertDatabaseMissing('users', ['email' => 'missingbase@test.com']);
    }

    public function test_new_monthly_employee_receives_transport_allowance_by_default(): void
    {
        $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Monthly Default',
            'email' => 'monthlydefault@test.com',
            'document_number' => '100000020',
            'salary_type' => 'monthly',
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
        ]);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'monthlydefault@test.com'))->first();
        $this->assertTrue($employee->receives_transport_allowance);
    }

    public function test_new_hourly_employee_does_not_receive_transport_allowance(): void
    {
        $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Hourly No Allowance',
            'email' => 'hourlyna@test.com',
            'document_number' => '100000021',
            'salary_type' => 'hourly',
            'hourly_rate' => 10000,
        ]);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'hourlyna@test.com'))->first();
        $this->assertFalse($employee->receives_transport_allowance);
    }

    public function test_admin_can_disable_transport_allowance_for_monthly_employee(): void
    {
        $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Monthly Off',
            'email' => 'monthlyoff@test.com',
            'document_number' => '100000022',
            'salary_type' => 'monthly',
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
            'receives_transport_allowance' => false,
        ]);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'monthlyoff@test.com'))->first();
        $this->assertFalse($employee->receives_transport_allowance);
    }

    public function test_store_prefills_hourly_rate_from_company_default(): void
    {
        // Sin hourly_rate explícito → toma el default sembrado de la empresa (SMLV/220 = 7958.66).
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Default Rate',
            'email' => 'defaultrate@test.com',
            'document_number' => '100000012',
        ]);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'defaultrate@test.com'))->first();
        $response->assertRedirect(route('employees.show', $employee));

        $this->assertEquals(7958.66, (float) $employee->hourly_rate);
    }

    public function test_admin_can_create_employee_with_custom_password(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Custom Pass Employee',
            'email' => 'custom@test.com',
            'document_number' => '100000002',
            'password' => 'MySecret123',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'custom@test.com']);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'custom@test.com'))->first();
        $response->assertRedirect(route('employees.show', $employee));
        $response->assertSessionHas('created_password', 'MySecret123');

        $user = User::where('email', 'custom@test.com')->first();
        $this->assertTrue(Hash::check('MySecret123', $user->password));
    }

    public function test_admin_can_create_employee_without_password_and_random_is_generated(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Random Pass Employee',
            'email' => 'random@test.com',
            'document_number' => '100000003',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'random@test.com']);

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'random@test.com'))->first();
        $response->assertRedirect(route('employees.show', $employee));

        $createdPassword = $response->getSession()->get('created_password');
        $this->assertNotNull($createdPassword);
        $this->assertGreaterThanOrEqual(16, strlen($createdPassword));

        $user = User::where('email', 'random@test.com')->first();
        $this->assertTrue(Hash::check($createdPassword, $user->password));
    }

    public function test_super_admin_can_create_employee_with_password(): void
    {
        $superAdmin = User::factory()->create(['company_id' => $this->company->id]);
        $superAdmin->assignRole('super-admin');

        $response = $this->actingAs($superAdmin)->post(route('employees.store'), [
            'name' => 'Super Admin Employee',
            'email' => 'superadmin-emp@test.com',
            'document_number' => '100000004',
            'password' => 'SuperSecret99',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'superadmin-emp@test.com']);
        $response->assertSessionHas('created_password', 'SuperSecret99');
    }

    public function test_password_validation_min_8_chars(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('employees.store'), [
            'name' => 'Short Pass Employee',
            'email' => 'short@test.com',
            'password' => 'short',
        ]);

        $response->assertSessionHasErrors(['password']);
        $this->assertDatabaseMissing('users', ['email' => 'short@test.com']);
    }

    public function test_admin_can_edit_employee(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.edit', $this->employee));

        $response->assertOk();
    }

    public function test_admin_can_update_employee(): void
    {
        $response = $this->actingAs($this->adminUser)->put(route('employees.update', $this->employee), [
            'name' => 'Updated Name',
            'email' => $this->employeeUser->email,
            'document_number' => '999999999',
        ]);

        $response->assertRedirect(route('employees.index'));
        $this->assertDatabaseHas('users', [
            'id' => $this->employeeUser->id,
            'name' => 'Updated Name',
        ]);
    }

    public function test_admin_can_delete_employee(): void
    {
        $response = $this->actingAs($this->adminUser)->delete(route('employees.destroy', $this->employee));

        $response->assertRedirect(route('employees.index'));
    }

    public function test_admin_cannot_delete_employee_with_payroll_charge_history(): void
    {
        $charge = EmployeePayrollCharge::factory()->forEmployee($this->employee)->voided()->create();

        $response = $this->actingAs($this->adminUser)->delete(route('employees.destroy', $this->employee));

        $response->assertSessionHasErrors('employee');
        $this->assertDatabaseHas('employees', ['id' => $this->employee->id]);
        $this->assertDatabaseHas('users', [
            'id' => $this->employeeUser->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('employee_payroll_charges', [
            'id' => $charge->id,
            'status' => 'Voided',
        ]);
    }

    public function test_admin_cannot_update_salary_of_employee_from_another_company(): void
    {
        // Empresa B con su propio empleado de salario mensual.
        $companyB = Company::create(['name' => 'Otra Empresa', 'slug' => 'otra-empresa']);
        $userB = User::factory()->create(['company_id' => $companyB->id]);
        $userB->assignRole('employee');
        $employeeB = Employee::create([
            'user_id' => $userB->id,
            'company_id' => $companyB->id,
            'document_number' => '200000001',
            'salary_type' => 'monthly',
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
        ]);

        // El admin de la empresa A intenta modificar el salario del empleado de la empresa B.
        $response = $this->actingAs($this->adminUser)->put(route('employees.update', $employeeB), [
            'name' => 'Hackeado',
            'email' => $userB->email,
            'document_number' => '200000001',
            'salary_type' => 'monthly',
            'monthly_base_salary' => 9999999,
            'hourly_rate' => 1,
        ]);

        // El CompanyScope excluye al empleado de otra empresa del route-model binding → 404.
        $response->assertNotFound();

        // El salario del empleado de la empresa B no se modificó.
        $this->assertDatabaseHas('employees', [
            'id' => $employeeB->id,
            'monthly_base_salary' => 2000000,
            'hourly_rate' => 8000,
        ]);
    }

    // --- Super admin access ---

    public function test_super_admin_can_access_employee_index(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super-admin');

        $response = $this->actingAs($superAdmin)->get(route('employees.index'));

        $response->assertOk();
    }

    // --- Guest access ---

    public function test_guest_cannot_access_employee_routes(): void
    {
        $response = $this->get(route('employees.index'));

        $response->assertRedirect(route('login'));
    }
}
