<?php

namespace Database\Factories;

use App\Domain\Employee\Enums\PayrollChargeCategory;
use App\Domain\Employee\Enums\PayrollChargeSource;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Domain\Employee\Models\EmployeePayrollCharge>
 */
class EmployeePayrollChargeFactory extends Factory
{
    protected $model = EmployeePayrollCharge::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_uuid' => (string) Str::uuid(),
            'submission_uuid' => (string) Str::uuid(),
            'employee_id' => Employee::factory(),
            'company_id' => fn (array $attributes): int => (int) Employee::withoutGlobalScopes()
                ->findOrFail($attributes['employee_id'])
                ->company_id,
            'category' => fake()->randomElement(PayrollChargeCategory::cases()),
            'amount' => fake()->numberBetween(10_000, 500_000),
            'description' => fake()->optional()->sentence(3),
            'business_date' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'occurred_at' => fake()->dateTimeBetween('-1 month', 'now'),
            'source' => PayrollChargeSource::Kiosk,
            'status' => PayrollChargeStatus::Active,
            'voided_by' => null,
            'voided_at' => null,
            'void_reason' => null,
        ];
    }

    public function forEmployee(Employee $employee): static
    {
        return $this->state(fn (): array => [
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
        ]);
    }

    public function productPurchase(): static
    {
        return $this->state(fn (): array => ['category' => PayrollChargeCategory::ProductPurchase]);
    }

    public function loan(): static
    {
        return $this->state(fn (): array => ['category' => PayrollChargeCategory::Loan]);
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => PayrollChargeStatus::Active,
            'voided_by' => null,
            'voided_at' => null,
            'void_reason' => null,
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'status' => PayrollChargeStatus::Voided,
            'voided_at' => now(),
            'void_reason' => 'Registro anulado para pruebas',
        ])->afterMaking(function (EmployeePayrollCharge $charge): void {
            if ($charge->voided_by === null) {
                $charge->voided_by = User::factory()->create([
                    'company_id' => $charge->company_id,
                ])->id;
            }
        });
    }
}
