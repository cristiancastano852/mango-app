<?php

namespace App\Domain\Employee\Models;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Location;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Models\Schedule;
use App\Domain\Shared\Traits\BelongsToCompany;
use App\Domain\TimeTracking\Models\BreakEntry;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use BelongsToCompany, HasFactory;

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    protected $fillable = [
        'user_id',
        'company_id',
        'department_id',
        'position_id',
        'employee_code',
        'document_number',
        'hire_date',
        'hourly_rate',
        'monthly_base_salary',
        'salary_type',
        'receives_transport_allowance',
        'dominical_payment_mode',
        'normal_day_value',
        'holiday_payment_mode',
        'schedule_id',
        'location_id',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'hourly_rate' => 'decimal:2',
            'monthly_base_salary' => 'decimal:2',
            'receives_transport_allowance' => 'boolean',
            'normal_day_value' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(BreakEntry::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(EmployeeAdjustment::class);
    }

    public function payrollCharges(): HasMany
    {
        return $this->hasMany(EmployeePayrollCharge::class);
    }
}
