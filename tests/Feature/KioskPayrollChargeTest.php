<?php

namespace Tests\Feature;

use App\Domain\Company\Models\Company;
use App\Domain\Employee\Enums\PayrollChargeCategory;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KioskPayrollChargeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.base_domain' => 'mango-app.test',
            'payroll.kiosk_charge_max_amount' => 2_000_000,
        ]);

        Role::create(['name' => 'employee']);
        $this->company = Company::create([
            'name' => 'Fonda Test',
            'slug' => 'fonda-test',
            'timezone' => 'America/Bogota',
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
    }

    private function tenantUrl(string $routeName): string
    {
        return 'http://'.$this->company->slug.'.'.config('tenancy.base_domain').route($routeName, [], false);
    }

    private function identifyEmployee(): string
    {
        $this->post($this->tenantUrl('kiosk.lookup'), [
            'document_number' => $this->employee->document_number,
        ])->assertRedirect(route('kiosk.index'));

        return session('kiosk_payroll_charge_submission_uuid');
    }

    /** @return array{category: string, amount: int, description: ?string, submission_uuid: string} */
    private function validPayload(?string $submissionUuid = null): array
    {
        return [
            'category' => PayrollChargeCategory::ProductPurchase->value,
            'amount' => 25_000,
            'description' => 'Almuerzo y bebidas',
            'submission_uuid' => $submissionUuid ?? $this->identifyEmployee(),
        ];
    }

    public function test_product_purchase_is_created_from_server_session(): void
    {
        $response = $this->post(
            $this->tenantUrl('kiosk.payroll-charges.store'),
            $this->validPayload(),
        );

        $response->assertRedirect(route('kiosk.index'));
        $this->assertDatabaseHas('employee_payroll_charges', [
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'category' => PayrollChargeCategory::ProductPurchase->value,
            'amount' => 25_000,
            'status' => PayrollChargeStatus::Active->value,
        ]);
        $this->assertDatabaseCount('employee_payroll_charges', 1);
        $this->assertDatabaseCount('employee_adjustments', 0);
        $this->assertNull(session('kiosk_employee_id'));
        $this->assertNull(session('kiosk_payroll_charge_submission_uuid'));
        $this->assertSame([
            'type' => 'payroll_charge',
            'category' => PayrollChargeCategory::ProductPurchase->value,
            'amount' => 25_000.0,
            'name' => $this->employee->user->name,
        ], session('kiosk_action'));
    }

    public function test_spanish_charge_copy_uses_pesos_and_valid_i18n_messages(): void
    {
        $messages = json_decode(
            (string) file_get_contents(resource_path('js/locales/es.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $charge = $messages['kiosk']['payroll_charge'];
        $confirmation = $messages['kiosk']['confirmation'];

        $this->assertArrayNotHasKey('max_amount', $charge);
        $this->assertSame('{amount} pesos', $charge['amount_in_pesos']);
        $this->assertSame('pesos', $charge['currency_name']);
        $this->assertSame('¡Registro exitoso!', $confirmation['titles']['payroll_charge']);
        $this->assertStringNotContainsString('@', json_encode($confirmation, JSON_THROW_ON_ERROR));
    }

    public function test_loan_accepts_an_empty_description(): void
    {
        $payload = $this->validPayload();
        $payload['category'] = PayrollChargeCategory::Loan->value;
        $payload['description'] = '   ';

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertRedirect(route('kiosk.index'));

        $charge = EmployeePayrollCharge::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(PayrollChargeCategory::Loan, $charge->category);
        $this->assertNull($charge->description);
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        foreach ([0, -1, 25.5, 2_000_001] as $amount) {
            $payload = $this->validPayload($this->identifyEmployee());
            $payload['amount'] = $amount;

            $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
                ->assertSessionHasErrors('amount');
        }

        $this->assertDatabaseCount('employee_payroll_charges', 0);
    }

    public function test_server_owned_fields_are_prohibited(): void
    {
        $payload = $this->validPayload();
        $payload['employee_id'] = Employee::factory()->create()->id;

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertSessionHasErrors('employee_id');

        $this->assertDatabaseCount('employee_payroll_charges', 0);
    }

    public function test_invalid_category_and_long_description_are_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['category'] = 'Other';
        $payload['description'] = str_repeat('a', 256);

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertSessionHasErrors(['category', 'description']);

        $this->assertDatabaseCount('employee_payroll_charges', 0);
    }

    public function test_expired_identity_cannot_create_a_charge(): void
    {
        $uuid = $this->identifyEmployee();

        $response = $this->withSession([
            'kiosk_employee_id' => $this->employee->id,
            'kiosk_company_id' => $this->company->id,
            'kiosk_verified_at' => now()->subSeconds(61)->timestamp,
            'kiosk_payroll_charge_submission_uuid' => $uuid,
        ])->post($this->tenantUrl('kiosk.payroll-charges.store'), $this->validPayload($uuid));

        $response->assertSessionHas('kiosk_error');
        $this->assertDatabaseCount('employee_payroll_charges', 0);
        $this->assertNull(session('kiosk_employee_id'));
    }

    public function test_intent_cannot_be_used_from_another_tenant(): void
    {
        $uuid = $this->identifyEmployee();
        $otherCompany = Company::create([
            'name' => 'Other Company',
            'slug' => 'other-company',
        ]);
        $url = 'http://'.$otherCompany->slug.'.'.config('tenancy.base_domain')
            .route('kiosk.payroll-charges.store', [], false);

        $this->post($url, $this->validPayload($uuid))
            ->assertSessionHas('kiosk_error');

        $this->assertDatabaseCount('employee_payroll_charges', 0);
    }

    public function test_previous_intent_is_rejected_after_a_new_lookup(): void
    {
        $firstUuid = $this->identifyEmployee();
        $secondUuid = $this->identifyEmployee();

        $this->assertNotSame($firstUuid, $secondUuid);
        $this->post(
            $this->tenantUrl('kiosk.payroll-charges.store'),
            $this->validPayload($firstUuid),
        )->assertSessionHas('kiosk_error');

        $this->assertDatabaseCount('employee_payroll_charges', 0);
    }

    public function test_business_date_uses_company_timezone(): void
    {
        CarbonImmutable::setTestNow('2026-08-15 03:30:00 UTC');

        try {
            $this->post(
                $this->tenantUrl('kiosk.payroll-charges.store'),
                $this->validPayload(),
            )->assertRedirect(route('kiosk.index'));

            $this->assertDatabaseHas('employee_payroll_charges', [
                'employee_id' => $this->employee->id,
                'business_date' => '2026-08-14 00:00:00',
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_inactive_employee_is_rejected_at_confirmation(): void
    {
        $uuid = $this->identifyEmployee();
        $this->employee->user->update(['is_active' => false]);

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $this->validPayload($uuid))
            ->assertForbidden();

        $this->assertDatabaseCount('employee_payroll_charges', 0);
        $this->assertNull(session('kiosk_employee_id'));
    }

    public function test_equivalent_retry_returns_existing_charge(): void
    {
        $uuid = $this->identifyEmployee();
        $payload = $this->validPayload($uuid);

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertRedirect(route('kiosk.index'));
        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertRedirect(route('kiosk.index'));

        $this->assertDatabaseCount('employee_payroll_charges', 1);
    }

    public function test_same_submission_with_different_payload_is_rejected(): void
    {
        $uuid = $this->identifyEmployee();
        $payload = $this->validPayload($uuid);
        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload);

        $payload['amount'] = 50_000;
        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertSessionHasErrors('submission_uuid');

        $this->assertDatabaseCount('employee_payroll_charges', 1);
        $this->assertDatabaseHas('employee_payroll_charges', ['submission_uuid' => $uuid, 'amount' => 25_000]);
    }

    public function test_submission_uuid_is_a_valid_uuid(): void
    {
        $this->assertTrue(Str::isUuid($this->identifyEmployee()));
    }

    public function test_financial_endpoint_has_a_dedicated_rate_limit(): void
    {
        $uuid = $this->identifyEmployee();
        $payload = $this->validPayload($uuid);
        unset($payload['amount']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
                ->assertSessionHasErrors('amount');
        }

        $this->post($this->tenantUrl('kiosk.payroll-charges.store'), $payload)
            ->assertTooManyRequests();
    }
}
