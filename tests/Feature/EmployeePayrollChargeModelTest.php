<?php

namespace Tests\Feature;

use App\Domain\Employee\Enums\PayrollChargeCategory;
use App\Domain\Employee\Enums\PayrollChargeSource;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeePayrollChargeModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_contains_financial_and_audit_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('employee_payroll_charges', [
            'public_uuid',
            'submission_uuid',
            'company_id',
            'employee_id',
            'category',
            'amount',
            'description',
            'business_date',
            'occurred_at',
            'source',
            'status',
            'voided_by',
            'voided_at',
            'void_reason',
        ]));

        $this->assertTrue(Schema::hasIndex('employee_payroll_charges', ['public_uuid'], 'unique'));
        $this->assertTrue(Schema::hasIndex('employee_payroll_charges', ['submission_uuid'], 'unique'));
    }

    public function test_model_casts_and_relationships_are_available(): void
    {
        $charge = EmployeePayrollCharge::factory()->loan()->voided()->create();

        $this->assertSame(PayrollChargeCategory::Loan, $charge->category);
        $this->assertSame(PayrollChargeSource::Kiosk, $charge->source);
        $this->assertSame(PayrollChargeStatus::Voided, $charge->status);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $charge->amount);
        $this->assertGreaterThan(0, (float) $charge->amount);
        $this->assertNotNull($charge->employee);
        $this->assertNotNull($charge->company);
        $this->assertNotNull($charge->voidedBy);
        $this->assertTrue($charge->employee->payrollCharges->contains($charge));
        $this->assertTrue($charge->company->payrollCharges->contains($charge));
        $this->assertTrue($charge->voidedBy->voidedPayrollCharges->contains($charge));
    }

    public function test_factory_states_preserve_active_and_voided_invariants(): void
    {
        $employee = Employee::factory()->create();
        $active = EmployeePayrollCharge::factory()->forEmployee($employee)->productPurchase()->active()->create();
        $voided = EmployeePayrollCharge::factory()->forEmployee($employee)->loan()->voided()->create();

        $this->assertSame(PayrollChargeCategory::ProductPurchase, $active->category);
        $this->assertSame(PayrollChargeStatus::Active, $active->status);
        $this->assertNull($active->voided_by);
        $this->assertNull($active->voided_at);
        $this->assertNull($active->void_reason);

        $this->assertSame(PayrollChargeStatus::Voided, $voided->status);
        $this->assertNotNull($voided->voided_by);
        $this->assertNotNull($voided->voided_at);
        $this->assertNotEmpty($voided->void_reason);
        $this->assertSame($employee->company_id, $voided->company_id);
    }

    public function test_scopes_filter_status_and_inclusive_business_period(): void
    {
        $employee = Employee::factory()->create();
        EmployeePayrollCharge::factory()->forEmployee($employee)->active()->create(['business_date' => '2026-08-01']);
        EmployeePayrollCharge::factory()->forEmployee($employee)->active()->create(['business_date' => '2026-08-15']);
        EmployeePayrollCharge::factory()->forEmployee($employee)->active()->create(['business_date' => '2026-08-16']);
        EmployeePayrollCharge::factory()->forEmployee($employee)->voided()->create(['business_date' => '2026-08-10']);

        $this->assertCount(2, EmployeePayrollCharge::query()->active()->forBusinessPeriod('2026-08-01', '2026-08-15')->get());
        $this->assertCount(1, EmployeePayrollCharge::query()->voided()->forBusinessPeriod('2026-08-01', '2026-08-15')->get());
    }
}
