<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Company\Models\SurchargeRule;
use App\Domain\Employee\Enums\PayrollChargeCategory;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeAdjustment;
use App\Domain\Employee\Models\EmployeePayrollCharge;
use App\Domain\Shared\Scopes\CompanyScope;
use App\Domain\TimeTracking\Models\BreakEntry;
use App\Domain\TimeTracking\Models\TimeEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class GenerateEmployeeReport
{
    public function __construct(
        private CalculateReportCosts $costCalculator,
        private CalculatePeriodBaseSalary $baseSalaryCalculator,
        private ResolveOvertimeSettlementWindow $settlementWindow,
        private ResolveNightSettlementWindow $nightSettlementWindow,
        private CalculateWeeklyOvertimeSettlement $weeklyOvertimeSettlement,
    ) {}

    /**
     * Genera el reporte individual de un empleado para un rango de fechas.
     *
     * Todas las agregaciones se hacen a nivel de BD para eficiencia.
     * No se itera en PHP sobre registros individuales para sumar.
     *
     * @return array{
     *     employee: array{id: int, name: string, department: ?string, position: ?string, hourly_rate: float, salary_type: string, monthly_base_salary: ?float},
     *     totals: array{days_worked: int, gross_hours: float, break_hours: float, paid_break_overage_hours: float, net_hours: float, regular_hours: float, night_hours: float, dominical_hours: float, night_dominical_hours: float, holiday_hours: float, night_holiday_hours: float, overtime_day_hours: float, overtime_night_hours: float, overtime_day_dominical_hours: float, overtime_night_dominical_hours: float, overtime_day_holiday_hours: float, overtime_night_holiday_hours: float, dominical_worked_days: int, holiday_worked_days: int},
     *     breaks_by_type: array<int, array{name: string, is_paid: bool, icon: string, color: string, total_minutes: float, count: int}>,
     *     daily_breakdown: array,
     *     cost_summary: array,
     *     period: array{start: string, end: string}
     * }
     */
    public function execute(int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate, bool $payOvertime = true, bool $includeDailyBreakdown = true, bool $includeBreaksByType = true, ?int $dominicalPayableCount = null, ?float $overtimePayableHours = null, int $deductedDays = 0): array
    {
        $employee = Employee::withoutGlobalScopes()
            ->with('user', 'department', 'position')
            ->findOrFail($employeeId);

        $rules = SurchargeRule::withoutGlobalScopes()
            ->where('company_id', $employee->company_id)
            ->firstOrFail();

        $totals = $this->aggregateTotals($employeeId, $startDate, $endDate);

        // En modo `weekly` las horas extra se liquidan por semanas completas (regla del domingo):
        // se suman sobre su propia ventana, distinta del rango del periodo de las horas base.
        $accrualMode = $rules->overtime_accrual_mode ?? 'daily';
        $overtimeWindow = $this->settlementWindow->execute($startDate, $endDate, $accrualMode);
        $this->overrideOvertimeTotals($totals, $employeeId, $overtimeWindow);
        $overtimeBalance = $accrualMode === 'weekly'
            ? $this->weeklyOvertimeSettlement->execute(
                $employee->company_id,
                [$employeeId],
                $overtimeWindow,
                (int) $rules->max_weekly_minutes,
            )[$employeeId]
            : $this->makeImmediateOvertimeBalance($totals);

        if ($accrualMode === 'weekly') {
            $this->applyWeeklyOvertimeSettlement($totals, $overtimeBalance['payable_overtime_minutes']);
        }

        // En modo `deferred` el recargo nocturno del día de corte se difiere al periodo siguiente:
        // el componente nocturno se liquida sobre la ventana corrida un día. Solo se consulta la BD
        // cuando aplica el diferimiento (en `immediate` se reutilizan los totales del periodo).
        $nightMode = $rules->night_settlement_mode ?? 'immediate';
        $nightWindow = $this->nightSettlementWindow->execute($startDate, $endDate, $nightMode);
        $nightWindowHours = $nightWindow['deferred']
            ? $this->aggregateNightWindowHours($employeeId, $nightWindow)
            : null;

        $workedDominicalDays = (int) ($totals->dominical_worked_days ?? 0);
        $workedHolidayDays = (int) ($totals->holiday_worked_days ?? 0);
        $adjustments = $this->getAdjustments($employeeId, $startDate, $endDate);
        $bonusTotal = array_sum(array_column(array_filter($adjustments, fn ($a) => $a['type'] === 'Bonus'), 'amount'));
        $deductionTotal = array_sum(array_column(array_filter($adjustments, fn ($a) => $a['type'] === 'Deduction'), 'amount'));
        $payrollCharges = $this->getPayrollCharges($employee->company_id, $employeeId, $startDate, $endDate);
        $breaksByType = $includeBreaksByType
            ? $this->aggregateBreaksByType($employeeId, $startDate, $endDate)
            : [];
        $dailyBreakdown = $includeDailyBreakdown
            ? $this->getDailyBreakdown($employeeId, $startDate, $endDate, $accrualMode, $overtimeWindow, $nightWindow)
            : [];

        $salaryType = $employee->salary_type ?? 'hourly';
        $baseSalary = $salaryType === 'monthly'
            ? $this->baseSalaryCalculator->execute((float) $employee->monthly_base_salary, $startDate, $endDate)
            : 0.0;

        // El auxilio se prorratea con el mismo mes comercial que el salario base, solo en
        // modo monthly y cuando el empleado lo recibe.
        $transportAllowance = $salaryType === 'monthly' && $employee->receives_transport_allowance
            ? $this->baseSalaryCalculator->execute((float) $rules->transport_allowance, $startDate, $endDate)
            : 0.0;
        $transportDeductionDayValue = $salaryType === 'monthly' && $employee->receives_transport_allowance
            ? round((float) $rules->transport_allowance / max(1, (int) config('payroll.commercial_month_days')), 2)
            : 0.0;

        $costSummary = $this->costCalculator->execute(
            (float) $employee->hourly_rate,
            [
                'regular_hours' => $totals->total_regular ?? 0,
                'night_hours' => $totals->total_night ?? 0,
                'dominical_hours' => $totals->total_dominical ?? 0,
                'night_dominical_hours' => $totals->total_night_dominical ?? 0,
                'holiday_hours' => $totals->total_holiday ?? 0,
                'night_holiday_hours' => $totals->total_night_holiday ?? 0,
                'overtime_day_hours' => $totals->total_overtime_day ?? 0,
                'overtime_night_hours' => $totals->total_overtime_night ?? 0,
                'overtime_day_dominical_hours' => $totals->total_overtime_day_dominical ?? 0,
                'overtime_night_dominical_hours' => $totals->total_overtime_night_dominical ?? 0,
                'overtime_day_holiday_hours' => $totals->total_overtime_day_holiday ?? 0,
                'overtime_night_holiday_hours' => $totals->total_overtime_night_holiday ?? 0,
            ],
            $rules,
            $payOvertime,
            $salaryType,
            $baseSalary,
            $transportAllowance,
            [
                'pay' => (bool) $rules->pay_dominical_by_default,
                'mode' => $employee->dominical_payment_mode ?? 'hour',
                'day_value' => (float) $employee->normal_day_value,
                'payable_count' => $dominicalPayableCount,
                'worked_days' => $workedDominicalDays,
            ],
            [
                'mode' => $employee->holiday_payment_mode ?? 'hour',
                'day_value' => (float) $employee->normal_day_value,
                'worked_days' => $workedHolidayDays,
            ],
            [
                'health' => (float) config('payroll.social_security.health'),
                'pension' => (float) config('payroll.social_security.pension'),
            ],
            [
                'bonus_total' => (float) $bonusTotal,
                'deduction_total' => (float) $deductionTotal,
            ],
            $overtimePayableHours,
            $nightWindowHours,
            $deductedDays,
            (float) $employee->normal_day_value,
            $transportDeductionDayValue,
            $payrollCharges['total'],
        );

        $costSummary['payroll_charge_count'] = $payrollCharges['count'];
        $costSummary['payroll_charge_product_purchase_total'] = $payrollCharges['product_purchase']['total'];
        $costSummary['payroll_charge_product_purchase_count'] = $payrollCharges['product_purchase']['count'];
        $costSummary['payroll_charge_loan_total'] = $payrollCharges['loan']['total'];
        $costSummary['payroll_charge_loan_count'] = $payrollCharges['loan']['count'];

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->user->name,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
                'hourly_rate' => (float) $employee->hourly_rate,
                'salary_type' => $salaryType,
                'monthly_base_salary' => $employee->monthly_base_salary !== null ? (float) $employee->monthly_base_salary : null,
            ],
            'totals' => [
                'days_worked' => (int) ($totals->days_worked ?? 0),
                'gross_hours' => round((float) ($totals->total_gross ?? 0), 2),
                'break_hours' => round((float) ($totals->total_breaks ?? 0), 2),
                'paid_break_overage_hours' => round((float) ($totals->total_paid_break_overage ?? 0), 2),
                'net_hours' => round((float) ($totals->total_net ?? 0), 2),
                'regular_hours' => round((float) ($totals->total_regular ?? 0), 2),
                'night_hours' => round((float) ($totals->total_night ?? 0), 2),
                'dominical_hours' => round((float) ($totals->total_dominical ?? 0), 2),
                'night_dominical_hours' => round((float) ($totals->total_night_dominical ?? 0), 2),
                'holiday_hours' => round((float) ($totals->total_holiday ?? 0), 2),
                'night_holiday_hours' => round((float) ($totals->total_night_holiday ?? 0), 2),
                'overtime_day_hours' => round((float) ($totals->total_overtime_day ?? 0), 2),
                'overtime_night_hours' => round((float) ($totals->total_overtime_night ?? 0), 2),
                'overtime_day_dominical_hours' => round((float) ($totals->total_overtime_day_dominical ?? 0), 2),
                'overtime_night_dominical_hours' => round((float) ($totals->total_overtime_night_dominical ?? 0), 2),
                'overtime_day_holiday_hours' => round((float) ($totals->total_overtime_day_holiday ?? 0), 2),
                'overtime_night_holiday_hours' => round((float) ($totals->total_overtime_night_holiday ?? 0), 2),
                'dominical_worked_days' => $workedDominicalDays,
                'holiday_worked_days' => $workedHolidayDays,
            ],
            'breaks_by_type' => $breaksByType,
            'daily_breakdown' => $dailyBreakdown,
            'adjustments' => $adjustments,
            'payroll_charges' => $payrollCharges['items'],
            'cost_summary' => $costSummary,
            'period' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
            ],
            'overtime_settlement' => [
                'mode' => $accrualMode,
                'start' => $overtimeWindow['start'],
                'end' => $overtimeWindow['end'],
                'deferred' => $overtimeWindow['deferred'],
                'worked_overtime_minutes' => $overtimeBalance['worked_overtime_minutes'],
                'balance_minutes' => $overtimeBalance['balance_minutes'],
                'offset_minutes' => $overtimeBalance['offset_minutes'],
                'payable_overtime_minutes' => $overtimeBalance['payable_overtime_minutes'],
                'deficit_minutes' => $overtimeBalance['deficit_minutes'],
                'weeks' => $overtimeBalance['weeks'],
            ],
            'night_settlement' => [
                'mode' => $nightMode,
                'start' => $nightWindow['start'],
                'end' => $nightWindow['end'],
                'deferred' => $nightWindow['deferred'],
            ],
        ];
    }

    private function applyWeeklyOvertimeSettlement(object $totals, int $payableOvertimeMinutes): void
    {
        $fields = $this->overtimeTotalFields();
        $classifiedOvertimeHours = array_sum(array_map(
            fn (string $field): float => (float) ($totals->{$field} ?? 0),
            $fields,
        ));

        if ($classifiedOvertimeHours <= 0) {
            foreach ($fields as $field) {
                $totals->{$field} = 0.0;
            }

            $totals->total_overtime_day = $payableOvertimeMinutes / 60;

            return;
        }

        $factor = ($payableOvertimeMinutes / 60) / $classifiedOvertimeHours;

        foreach ($fields as $field) {
            $totals->{$field} = (float) $totals->{$field} * $factor;
        }
    }

    /**
     * @return array{worked_overtime_minutes: int, balance_minutes: int, offset_minutes: int, payable_overtime_minutes: int, deficit_minutes: int, payable_factor: float, weeks: array}
     */
    private function makeImmediateOvertimeBalance(object $totals): array
    {
        $workedMinutes = (int) round(array_sum(array_map(
            fn (string $field): float => (float) ($totals->{$field} ?? 0),
            $this->overtimeTotalFields(),
        )) * 60);

        return [
            'worked_overtime_minutes' => $workedMinutes,
            'balance_minutes' => $workedMinutes,
            'offset_minutes' => 0,
            'payable_overtime_minutes' => $workedMinutes,
            'deficit_minutes' => 0,
            'payable_factor' => $workedMinutes > 0 ? 1.0 : 0.0,
            'weeks' => [],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function overtimeTotalFields(): array
    {
        return [
            'total_overtime_day',
            'total_overtime_night',
            'total_overtime_day_dominical',
            'total_overtime_night_dominical',
            'total_overtime_day_holiday',
            'total_overtime_night_holiday',
        ];
    }

    /**
     * Suma las horas de los 3 buckets nocturnos sobre la ventana de liquidación nocturna corrida.
     * Una sola query; solo se invoca en modo `deferred` (en `immediate` se reutilizan los totales).
     *
     * @param  array{start: string, end: string, deferred: bool}  $window
     * @return array{night_hours: float, night_dominical_hours: float, night_holiday_hours: float}
     */
    private function aggregateNightWindowHours(int $employeeId, array $window): array
    {
        $row = TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$window['start'], $window['end']])
            ->whereNotNull('clock_out')
            ->selectRaw('
                COALESCE(SUM(night_hours), 0) as night_hours,
                COALESCE(SUM(night_dominical_hours), 0) as night_dominical_hours,
                COALESCE(SUM(night_holiday_hours), 0) as night_holiday_hours
            ')
            ->first();

        return [
            'night_hours' => (float) $row->night_hours,
            'night_dominical_hours' => (float) $row->night_dominical_hours,
            'night_holiday_hours' => (float) $row->night_holiday_hours,
        ];
    }

    /**
     * Sobrescribe las 6 columnas de overtime de los totales con la suma sobre la ventana de
     * liquidación semanal. En modo `daily` la ventana coincide con el periodo, así que el
     * resultado es idéntico al cálculo base.
     *
     * @param  array{start: ?string, end: ?string, deferred: bool}  $window
     */
    private function overrideOvertimeTotals(object $totals, int $employeeId, array $window): void
    {
        $overtimeFields = $this->overtimeTotalFields();

        if ($window['start'] === null || $window['end'] === null) {
            foreach ($overtimeFields as $field) {
                $totals->{$field} = 0;
            }

            return;
        }

        $overtime = TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$window['start'], $window['end']])
            ->whereNotNull('clock_out')
            ->selectRaw('
                COALESCE(SUM(overtime_day_hours), 0) as total_overtime_day,
                COALESCE(SUM(overtime_night_hours), 0) as total_overtime_night,
                COALESCE(SUM(overtime_day_dominical_hours), 0) as total_overtime_day_dominical,
                COALESCE(SUM(overtime_night_dominical_hours), 0) as total_overtime_night_dominical,
                COALESCE(SUM(overtime_day_holiday_hours), 0) as total_overtime_day_holiday,
                COALESCE(SUM(overtime_night_holiday_hours), 0) as total_overtime_night_holiday
            ')
            ->first();

        foreach ($overtimeFields as $field) {
            $totals->{$field} = $overtime->{$field};
        }
    }

    /**
     * Obtiene los ajustes de nómina (bonos/deducciones) del empleado cuya fecha cae dentro
     * del periodo, ordenados por fecha. Se aplican después del neto a pagar.
     *
     * @return array<int, array{id: int, date: string, type: string, amount: float, concept: string, note: ?string}>
     */
    private function getAdjustments(int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return EmployeeAdjustment::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employeeId)
            ->whereDate('date', '>=', $startDate->toDateString())
            ->whereDate('date', '<=', $endDate->toDateString())
            ->orderBy('date')
            ->get()
            ->map(fn (EmployeeAdjustment $adjustment) => [
                'id' => $adjustment->id,
                'date' => $adjustment->date->toDateString(),
                'type' => $adjustment->type->value,
                'amount' => (float) $adjustment->amount,
                'concept' => $adjustment->concept,
                'note' => $adjustment->note,
            ])
            ->all();
    }

    /**
     * @return array{
     *     total: float,
     *     count: int,
     *     product_purchase: array{total: float, count: int},
     *     loan: array{total: float, count: int},
     *     items: array<int, array<string, mixed>>
     * }
     */
    private function getPayrollCharges(int $companyId, int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $baseQuery = EmployeePayrollCharge::withoutGlobalScopes([CompanyScope::class])
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->forBusinessPeriod($startDate->toDateString(), $endDate->toDateString());

        $summary = (clone $baseQuery)
            ->active()
            ->select('category')
            ->selectRaw('COUNT(*) as charge_count, COALESCE(SUM(amount), 0) as charge_total')
            ->groupBy('category')
            ->get()
            ->keyBy(fn (EmployeePayrollCharge $charge): string => $charge->category->value);

        $categorySummary = function (PayrollChargeCategory $category) use ($summary): array {
            $row = $summary->get($category->value);

            return [
                'total' => round((float) ($row?->getAttribute('charge_total') ?? 0), 2),
                'count' => (int) ($row?->getAttribute('charge_count') ?? 0),
            ];
        };

        $productPurchase = $categorySummary(PayrollChargeCategory::ProductPurchase);
        $loan = $categorySummary(PayrollChargeCategory::Loan);

        $items = (clone $baseQuery)
            ->with('voidedBy:id,name')
            ->orderBy('business_date')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (EmployeePayrollCharge $charge): array => [
                'public_uuid' => $charge->public_uuid,
                'business_date' => $charge->business_date->toDateString(),
                'occurred_at' => $charge->occurred_at->toIso8601String(),
                'category' => $charge->category->value,
                'amount' => (float) $charge->amount,
                'description' => $charge->description,
                'status' => $charge->status->value,
                'voided_at' => $charge->voided_at?->toIso8601String(),
                'void_reason' => $charge->void_reason,
                'voided_by' => $charge->voidedBy ? [
                    'id' => $charge->voidedBy->id,
                    'name' => $charge->voidedBy->name,
                ] : null,
            ])
            ->all();

        return [
            'total' => round($productPurchase['total'] + $loan['total'], 2),
            'count' => $productPurchase['count'] + $loan['count'],
            'product_purchase' => $productPurchase,
            'loan' => $loan,
            'items' => $items,
        ];
    }

    /**
     * Agrega totales de horas a nivel de BD con una sola query. Incluye el conteo de días
     * dominicales y festivos distintos trabajados (COUNT DISTINCT CASE), para el modo de pago
     * por día — evita queries extra. Limitación aceptada: cuenta por entry.date, no por la
     * fecha calendario real de las horas (cruce de medianoche).
     */
    private function aggregateTotals(int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate): object
    {
        return TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereNotNull('clock_out')
            ->selectRaw('
                COUNT(*) as days_worked,
                COALESCE(SUM(gross_hours), 0) as total_gross,
                COALESCE(SUM(break_hours), 0) as total_breaks,
                COALESCE(SUM(paid_break_overage_hours), 0) as total_paid_break_overage,
                COALESCE(SUM(net_hours), 0) as total_net,
                COALESCE(SUM(regular_hours), 0) as total_regular,
                COALESCE(SUM(night_hours), 0) as total_night,
                COALESCE(SUM(dominical_hours), 0) as total_dominical,
                COALESCE(SUM(night_dominical_hours), 0) as total_night_dominical,
                COALESCE(SUM(holiday_hours), 0) as total_holiday,
                COALESCE(SUM(night_holiday_hours), 0) as total_night_holiday,
                COALESCE(SUM(overtime_day_hours), 0) as total_overtime_day,
                COALESCE(SUM(overtime_night_hours), 0) as total_overtime_night,
                COALESCE(SUM(overtime_day_dominical_hours), 0) as total_overtime_day_dominical,
                COALESCE(SUM(overtime_night_dominical_hours), 0) as total_overtime_night_dominical,
                COALESCE(SUM(overtime_day_holiday_hours), 0) as total_overtime_day_holiday,
                COALESCE(SUM(overtime_night_holiday_hours), 0) as total_overtime_night_holiday,
                COUNT(DISTINCT CASE WHEN (dominical_hours > 0 OR night_dominical_hours > 0 OR overtime_day_dominical_hours > 0 OR overtime_night_dominical_hours > 0) THEN time_entries.date END) as dominical_worked_days,
                COUNT(DISTINCT CASE WHEN (holiday_hours > 0 OR night_holiday_hours > 0 OR overtime_day_holiday_hours > 0 OR overtime_night_holiday_hours > 0) THEN time_entries.date END) as holiday_worked_days
            ')
            ->first();
    }

    /**
     * Agrega pausas por tipo con join a break_types a nivel de BD.
     *
     * @return array<array{name: string, is_paid: bool, total_minutes: float, count: int}>
     */
    private function aggregateBreaksByType(int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return DB::table('breaks')
            ->join('break_types', 'breaks.break_type_id', '=', 'break_types.id')
            ->join('time_entries', 'breaks.time_entry_id', '=', 'time_entries.id')
            ->where('breaks.employee_id', $employeeId)
            ->whereBetween('time_entries.date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereNull('time_entries.deleted_at')
            ->whereNotNull('breaks.ended_at')
            ->groupBy('break_types.id', 'break_types.name', 'break_types.is_paid', 'break_types.icon', 'break_types.color')
            ->selectRaw('
                break_types.name,
                break_types.is_paid,
                break_types.icon,
                break_types.color,
                COALESCE(SUM(breaks.duration_minutes), 0) as total_minutes,
                COUNT(*) as count
            ')
            ->orderByDesc('total_minutes')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'is_paid' => (bool) $row->is_paid,
                'icon' => $row->icon,
                'color' => $row->color,
                'total_minutes' => round((float) $row->total_minutes, 0),
                'count' => (int) $row->count,
            ])
            ->toArray();
    }

    /**
     * Obtiene el desglose diario con horario y pausas. Gracias al unique(employee_id, date)
     * cada entry equivale a un día; los turnos en curso (sin clock_out) se incluyen con
     * status 'in_progress' y horas en null — los totales del período no los consideran.
     *
     * @return array<array{date: string, clock_in: ?string, clock_out: ?string, status: string, gross_hours: ?float, break_hours: ?float, paid_break_hours: ?float, paid_break_overage_hours: ?float, net_hours: ?float, regular_hours: ?float, night_hours: ?float, dominical_hours: ?float, night_dominical_hours: ?float, holiday_hours: ?float, night_holiday_hours: ?float, overtime_day_hours: ?float, overtime_night_hours: ?float, overtime_day_dominical_hours: ?float, overtime_night_dominical_hours: ?float, overtime_day_holiday_hours: ?float, overtime_night_holiday_hours: ?float, breaks: array}>
     */
    private function getDailyBreakdown(int $employeeId, CarbonInterface $startDate, CarbonInterface $endDate, string $accrualMode = 'daily', array $overtimeWindow = [], array $nightWindow = []): array
    {
        return TimeEntry::withoutGlobalScopes([CompanyScope::class])
            ->with([
                'breaks' => fn ($query) => $query->withoutGlobalScopes()->orderBy('started_at'),
                'breaks.breakType' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->orderBy('date')
            ->get()
            ->map(fn (TimeEntry $entry) => $this->mapDay($entry, $accrualMode, $overtimeWindow, $nightWindow))
            ->toArray();
    }

    /**
     * Indica si el recargo extra del día se difiere al próximo periodo: solo en modo `weekly`,
     * cuando el día pertenece a la semana de cierre (sin domingo dueño en el periodo, o posterior
     * al último domingo liquidado).
     *
     * @param  array{start: ?string, end: ?string, deferred: bool}  $overtimeWindow
     */
    private function isOvertimeDeferred(TimeEntry $entry, string $accrualMode, array $overtimeWindow): bool
    {
        if ($accrualMode !== 'weekly') {
            return false;
        }

        $date = substr((string) $entry->date, 0, 10);

        return $overtimeWindow['end'] === null || $date > $overtimeWindow['end'];
    }

    /**
     * Indica si el recargo nocturno del día se difiere al próximo periodo: solo en modo `deferred`,
     * para el día de corte (posterior al fin de la ventana nocturna corrida).
     *
     * @param  array{start: string, end: string, deferred: bool}  $nightWindow
     */
    private function isNightDeferred(TimeEntry $entry, array $nightWindow): bool
    {
        if (($nightWindow['deferred'] ?? false) !== true) {
            return false;
        }

        return substr((string) $entry->date, 0, 10) > $nightWindow['end'];
    }

    /**
     * @param  array{start: ?string, end: ?string, deferred: bool}  $overtimeWindow
     * @param  array{start: string, end: string, deferred: bool}  $nightWindow
     * @return array<string, mixed>
     */
    private function mapDay(TimeEntry $entry, string $accrualMode = 'daily', array $overtimeWindow = [], array $nightWindow = []): array
    {
        $inProgress = $entry->clock_out === null;

        $hours = [
            'gross_hours', 'break_hours', 'paid_break_overage_hours', 'net_hours', 'regular_hours',
            'night_hours', 'dominical_hours', 'night_dominical_hours', 'holiday_hours', 'night_holiday_hours',
            'overtime_day_hours', 'overtime_night_hours', 'overtime_day_dominical_hours',
            'overtime_night_dominical_hours', 'overtime_day_holiday_hours', 'overtime_night_holiday_hours',
        ];

        $day = [
            'date' => substr((string) $entry->date, 0, 10),
            'clock_in' => $entry->clock_in?->toIso8601String(),
            'clock_out' => $entry->clock_out?->toIso8601String(),
            'status' => $inProgress ? 'in_progress' : $entry->status,
            'paid_break_hours' => $inProgress ? null : $entry->paidBreakHours(),
            'overtime_deferred' => $inProgress ? false : $this->isOvertimeDeferred($entry, $accrualMode, $overtimeWindow),
            'night_deferred' => $inProgress ? false : $this->isNightDeferred($entry, $nightWindow),
            'breaks' => $entry->breaks->map(fn (BreakEntry $break) => $break->toDisplayArray())->all(),
        ];

        foreach ($hours as $field) {
            $day[$field] = $inProgress ? null : round((float) $entry->{$field}, 2);
        }

        return $day;
    }
}
