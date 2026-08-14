<?php

namespace App\Domain\Employee\Models;

use App\Domain\Employee\Enums\PayrollChargeCategory;
use App\Domain\Employee\Enums\PayrollChargeSource;
use App\Domain\Employee\Enums\PayrollChargeStatus;
use App\Domain\Shared\Traits\BelongsToCompany;
use App\Models\User;
use Database\Factories\EmployeePayrollChargeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePayrollCharge extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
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
    ];

    protected static function newFactory(): EmployeePayrollChargeFactory
    {
        return EmployeePayrollChargeFactory::new();
    }

    protected function casts(): array
    {
        return [
            'category' => PayrollChargeCategory::class,
            'amount' => 'decimal:2',
            'business_date' => 'date',
            'occurred_at' => 'datetime',
            'source' => PayrollChargeSource::class,
            'status' => PayrollChargeStatus::class,
            'voided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', PayrollChargeStatus::Active);
    }

    public function scopeVoided(Builder $query): Builder
    {
        return $query->where('status', PayrollChargeStatus::Voided);
    }

    public function scopeForBusinessPeriod(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query
            ->whereDate('business_date', '>=', $startDate)
            ->whereDate('business_date', '<=', $endDate);
    }
}
