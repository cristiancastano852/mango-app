<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeeReportExport implements WithMultipleSheets
{
    public function __construct(private array $report) {}

    public function sheets(): array
    {
        return [
            new EmployeeReportSummarySheet($this->report),
            new EmployeeReportDailySheet($this->report),
            new EmployeeReportPayrollChargesSheet($this->report),
        ];
    }
}

class EmployeeReportSummarySheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private array $report) {}

    public function title(): string
    {
        return 'Resumen';
    }

    public function headings(): array
    {
        $headings = [
            ['Reporte Individual - '.$this->report['employee']['name']],
            ['Período: '.$this->report['period']['start'].' a '.$this->report['period']['end']],
            ['Departamento: '.($this->report['employee']['department'] ?? 'N/A').' | Cargo: '.($this->report['employee']['position'] ?? 'N/A')],
        ];

        foreach ($this->settlementNotes() as $note) {
            $headings[] = [$note];
        }

        $headings[] = [];
        $headings[] = ['Concepto', 'Horas', 'Recargo %', 'Costo'];

        return $headings;
    }

    /**
     * Notas de liquidación (overtime semanal y/o recargo nocturno diferido) que se anteponen a la
     * tabla. Cada nota ocupa una fila; el encabezado de la tabla se corre según cuántas haya.
     *
     * @return array<int, string>
     */
    private function settlementNotes(): array
    {
        return array_values(array_filter([
            $this->overtimeSettlementNote(),
            $this->nightSettlementNote(),
        ]));
    }

    /**
     * Nota del rango de liquidación del recargo nocturno en modo diferido.
     */
    private function nightSettlementNote(): ?string
    {
        $settlement = $this->report['night_settlement'] ?? null;
        if (($settlement['mode'] ?? 'immediate') !== 'deferred') {
            return null;
        }

        return 'Recargo nocturno liquidado del rango '.$settlement['start'].' a '.$settlement['end'].'. El recargo nocturno del día de corte se paga en la siguiente quincena.';
    }

    /**
     * Nota del rango de liquidación de horas extra en modo semanal (regla del domingo).
     */
    private function overtimeSettlementNote(): ?string
    {
        $settlement = $this->report['overtime_settlement'] ?? null;
        if (($settlement['mode'] ?? 'daily') !== 'weekly') {
            return null;
        }

        $note = ($settlement['start'] ?? null) && ($settlement['end'] ?? null)
            ? 'Horas extra liquidadas de las semanas '.$settlement['start'].' a '.$settlement['end'].' (semanas con domingo dentro del periodo).'
            : 'Este periodo no cierra ninguna semana completa: las horas extra se liquidan en el próximo periodo.';

        if ($settlement['deferred'] ?? false) {
            $note .= ' La semana en curso al cierre se liquida en el próximo periodo.';
        }

        return $note;
    }

    public function array(): array
    {
        $totals = $this->report['totals'];
        $costs = $this->report['cost_summary'];

        $surcharges = collect($costs['details'])->keyBy('type');
        $payOvertime = $costs['pay_overtime'] ?? true;
        $overtimeCost = fn (float|int $value) => $payOvertime ? $value : 'Compensado con tiempo';
        $isMonthly = ($costs['salary_type'] ?? 'hourly') === 'monthly';

        $rows = [
            ['Días trabajados', $totals['days_worked'], '', ''],
            ['Horas brutas', $totals['gross_hours'], '', ''],
            ['Horas en pausas', $totals['break_hours'], '', ''],
            ['Exceso pausas pagadas (descontado)', $totals['paid_break_overage_hours'] ?? 0, '', ''],
            ['Horas netas', $totals['net_hours'], '', ''],
        ];

        $rows = array_merge($rows, $this->weeklySettlementRows(), [[]]);

        if ($isMonthly) {
            $rows[] = ['Salario base del periodo', '', '', $costs['base'] ?? 0];
        }

        if (($costs['transport_allowance'] ?? 0) > 0) {
            $rows[] = ['Auxilio de transporte', '', '', $costs['transport_allowance']];
        }

        // Las horas vienen de details[] (horas de presentación): el recargo premium colapsado
        // se funde en su base (night/overtime) y el renglón premium queda en 0h, igual que el costo.
        $hours = fn (string $type, float $fallback): float => (float) ($surcharges[$type]['hours'] ?? $fallback);

        // Flag de pago por recargo premium; los tipos ausentes nunca se ocultan.
        $premiumPayFlag = [
            'dominical' => $costs['pay_dominical'] ?? true,
            'night_dominical' => $costs['pay_night_dominical'] ?? true,
            'night_holiday' => $costs['pay_night_holiday'] ?? true,
            'overtime_day_dominical' => $costs['pay_overtime_dominical'] ?? true,
            'overtime_night_dominical' => ($costs['pay_overtime_dominical'] ?? true) && ($costs['pay_overtime_night'] ?? true),
            'overtime_day_holiday' => $costs['pay_overtime_holiday'] ?? true,
            'overtime_night_holiday' => ($costs['pay_overtime_holiday'] ?? true) && ($costs['pay_overtime_night'] ?? true),
            'overtime_night' => $costs['pay_overtime_night'] ?? true,
        ];
        // Oculta la fila premium cuando su toggle está OFF y no representa pago real (0h y $0).
        $showRow = function (string $type) use ($premiumPayFlag, $costs, $surcharges): bool {
            $flag = $premiumPayFlag[$type] ?? true;
            if ($flag) {
                return true;
            }

            return (float) ($costs[$type] ?? 0) !== 0.0 || (float) ($surcharges[$type]['hours'] ?? 0) !== 0.0;
        };
        // En modo por día, mostrar días en lugar de horas para dominical/festivo.
        $dominicalByDay = ($costs['dominical_mode'] ?? 'hour') === 'day';
        $holidayByDay = ($costs['holiday_mode'] ?? 'hour') === 'day';
        $daysLabel = fn (int $n): string => $n.' '.($n === 1 ? 'día' : 'días');
        $dominicalQty = $dominicalByDay ? $daysLabel((int) ($costs['dominical_paid_days'] ?? 0)) : $hours('dominical', $totals['dominical_hours']);
        $holidayQty = $holidayByDay ? $daysLabel((int) ($costs['holiday_worked_days'] ?? 0)) : $hours('holiday', $totals['holiday_hours']);

        $rows[] = ['Horas ordinarias', $hours('regular', $totals['regular_hours']), ($surcharges['regular']['surcharge'] ?? 0).'%', $costs['regular']];
        $rows[] = ['Horas nocturnas', $hours('night', $totals['night_hours']), ($surcharges['night']['surcharge'] ?? 35).'%', $costs['night']];
        if ($showRow('dominical')) {
            $rows[] = ['Horas dominicales', $dominicalQty, ($surcharges['dominical']['surcharge'] ?? 75).'%', $costs['dominical']];
        }
        if ($showRow('night_dominical')) {
            $rows[] = ['Horas nocturnas dominicales', $hours('night_dominical', $totals['night_dominical_hours']), ($surcharges['night_dominical']['surcharge'] ?? 110).'%', $costs['night_dominical']];
        }
        $rows[] = ['Horas festivas', $holidayQty, ($surcharges['holiday']['surcharge'] ?? 75).'%', $costs['holiday']];
        if ($showRow('night_holiday')) {
            $rows[] = ['Horas nocturnas festivas', $hours('night_holiday', $totals['night_holiday_hours']), ($surcharges['night_holiday']['surcharge'] ?? 110).'%', $costs['night_holiday']];
        }
        $rows[] = ['Horas extra diurnas', $hours('overtime_day', $totals['overtime_day_hours']), ($surcharges['overtime_day']['surcharge'] ?? 25).'%', $overtimeCost($costs['overtime_day'])];
        if ($showRow('overtime_night')) {
            $rows[] = ['Horas extra nocturnas', $hours('overtime_night', $totals['overtime_night_hours']), ($surcharges['overtime_night']['surcharge'] ?? 75).'%', $overtimeCost($costs['overtime_night'])];
        }
        if ($showRow('overtime_day_dominical')) {
            $rows[] = ['Horas extra dominicales diurnas', $hours('overtime_day_dominical', $totals['overtime_day_dominical_hours']), ($surcharges['overtime_day_dominical']['surcharge'] ?? 100).'%', $overtimeCost($costs['overtime_day_dominical'])];
        }
        if ($showRow('overtime_night_dominical')) {
            $rows[] = ['Horas extra dominicales nocturnas', $hours('overtime_night_dominical', $totals['overtime_night_dominical_hours']), ($surcharges['overtime_night_dominical']['surcharge'] ?? 150).'%', $overtimeCost($costs['overtime_night_dominical'])];
        }
        if ($showRow('overtime_day_holiday')) {
            $rows[] = ['Horas extra festivas diurnas', $hours('overtime_day_holiday', $totals['overtime_day_holiday_hours']), ($surcharges['overtime_day_holiday']['surcharge'] ?? 100).'%', $overtimeCost($costs['overtime_day_holiday'])];
        }
        if ($showRow('overtime_night_holiday')) {
            $rows[] = ['Horas extra festivas nocturnas', $hours('overtime_night_holiday', $totals['overtime_night_holiday_hours']), ($surcharges['overtime_night_holiday']['surcharge'] ?? 150).'%', $overtimeCost($costs['overtime_night_holiday'])];
        }

        $rows = array_merge($rows, [
            [],
            ['TOTAL DEVENGADO', $totals['net_hours'], '', $costs['total']],
            ['Salud ('.$costs['health_rate'].'%)', '', '', -$costs['health_deduction']],
            ['Pensión ('.$costs['pension_rate'].'%)', '', '', -$costs['pension_deduction']],
            ['NETO A PAGAR', '', '', $costs['net_pay']],
        ]);

        $adjustments = $this->report['adjustments'] ?? [];
        foreach ($adjustments as $adjustment) {
            $isBonus = $adjustment['type'] === 'Bonus';
            $label = $isBonus ? 'Bonificación' : 'Deducción';
            if (! empty($adjustment['concept'])) {
                $label .= ': '.$adjustment['concept'];
            }
            $rows[] = [$label, '', '', $isBonus ? $adjustment['amount'] : -$adjustment['amount']];
        }

        $deductedDays = (int) ($costs['deducted_days'] ?? 0);
        $dayDeduction = (float) ($costs['day_deduction'] ?? 0);
        if ($deductedDays > 0) {
            $label = 'Descuento por días ('.$deductedDays.' × '.$costs['day_deduction_value'];
            if (($costs['transport_day_deduction_value'] ?? 0) > 0) {
                $label .= '; salario '.$costs['salary_day_deduction_value'].' + auxilio '.$costs['transport_day_deduction_value'];
            }

            $rows[] = [$label.')', '', '', -$dayDeduction];
        }

        $payrollChargeTotal = (float) ($costs['payroll_charge_total'] ?? 0);
        $payrollChargeCount = (int) ($costs['payroll_charge_count'] ?? 0);
        if ($payrollChargeCount > 0) {
            $productCount = (int) ($costs['payroll_charge_product_purchase_count'] ?? 0);
            $productTotal = (float) ($costs['payroll_charge_product_purchase_total'] ?? 0);
            $loanCount = (int) ($costs['payroll_charge_loan_count'] ?? 0);
            $loanTotal = (float) ($costs['payroll_charge_loan_total'] ?? 0);
            $label = "Compras y préstamos ({$payrollChargeCount}) · Productos: {$productCount} / {$productTotal} · Préstamos: {$loanCount} / {$loanTotal}";
            $rows[] = [$label, '', '', -$payrollChargeTotal];
        }

        if (! empty($adjustments) || $deductedDays > 0 || $payrollChargeCount > 0) {
            $rows[] = ['TOTAL A PAGAR', '', '', $costs['final_pay']];
        }

        if (! empty($this->report['breaks_by_type'])) {
            $rows[] = [];
            $rows[] = ['--- Pausas ---', 'Minutos', 'Cantidad', 'Pagada'];
            foreach ($this->report['breaks_by_type'] as $breakType) {
                $rows[] = [
                    $breakType['name'],
                    $breakType['total_minutes'],
                    $breakType['count'],
                    $breakType['is_paid'] ? 'Sí' : 'No',
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function weeklySettlementRows(): array
    {
        $settlement = $this->report['overtime_settlement'] ?? null;
        if (($settlement['mode'] ?? 'daily') !== 'weekly') {
            return [];
        }

        $rows = [
            ['--- Balance semanal de horas extra ---', '', '', ''],
            ['Horas extra trabajadas', $this->formatMinutes((int) ($settlement['worked_overtime_minutes'] ?? 0)), '', ''],
            ['Compensadas entre semanas', '-'.$this->formatMinutes((int) ($settlement['offset_minutes'] ?? 0)), '', ''],
            ['Horas extra liquidadas', $this->formatMinutes((int) ($settlement['payable_overtime_minutes'] ?? 0)), '', ''],
            ['Tiempo faltante (informativo, sin descuento)', $this->formatMinutes((int) ($settlement['deficit_minutes'] ?? 0)), '', ''],
        ];

        foreach ($settlement['weeks'] ?? [] as $week) {
            $balance = (int) $week['balance_minutes'];
            $rows[] = [
                'Semana '.$week['start'].' a '.$week['end'],
                $this->formatMinutes((int) $week['worked_minutes']),
                ($balance > 0 ? '+' : ($balance < 0 ? '-' : '')).$this->formatMinutes(abs($balance)),
                '',
            ];
        }

        return $rows;
    }

    private function formatMinutes(int $minutes): string
    {
        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }

    public function styles(Worksheet $sheet): array
    {
        // La fila de encabezados de la tabla se corre según cuántas notas de liquidación haya.
        $headerRow = 5 + count($this->settlementNotes());

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['italic' => true]],
            3 => ['font' => ['italic' => true]],
            $headerRow => ['font' => ['bold' => true]],
        ];
    }
}

class EmployeeReportDailySheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private array $report) {}

    public function title(): string
    {
        return 'Detalle Diario';
    }

    public function headings(): array
    {
        return [
            'Fecha',
            'Entrada',
            'Salida',
            'Horas brutas',
            'Pausas',
            'Horas netas',
            'Ordinarias',
            'Nocturnas',
            'Dominicales',
            'Noc. Dominicales',
            'Festivas',
            'Noc. Festivas',
            'Extra Diurnas',
            'Extra Nocturnas',
            'Extra Dom Diurnas',
            'Extra Dom Nocturnas',
            'Extra Fest Diurnas',
            'Extra Fest Nocturnas',
        ];
    }

    public function array(): array
    {
        $finishedDays = array_filter(
            $this->report['daily_breakdown'],
            fn (array $day) => ($day['status'] ?? null) !== 'in_progress',
        );

        return array_map(fn (array $day) => [
            $day['date'],
            isset($day['clock_in']) ? Carbon::parse($day['clock_in'])->format('g:i A') : '',
            isset($day['clock_out']) ? Carbon::parse($day['clock_out'])->format('g:i A') : '',
            $day['gross_hours'],
            $day['break_hours'],
            $day['net_hours'],
            $day['regular_hours'],
            $day['night_hours'],
            $day['dominical_hours'],
            $day['night_dominical_hours'],
            $day['holiday_hours'],
            $day['night_holiday_hours'],
            $day['overtime_day_hours'],
            $day['overtime_night_hours'],
            $day['overtime_day_dominical_hours'],
            $day['overtime_night_dominical_hours'],
            $day['overtime_day_holiday_hours'],
            $day['overtime_night_holiday_hours'],
        ], array_values($finishedDays));
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}

class EmployeeReportPayrollChargesSheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private array $report) {}

    public function title(): string
    {
        return 'Movimientos';
    }

    public function headings(): array
    {
        return [
            'Fecha',
            'Hora',
            'Categoría',
            'Descripción',
            'Monto',
            'Estado',
            'Anulado por',
            'Fecha de anulación',
            'Motivo',
        ];
    }

    public function array(): array
    {
        return array_map(fn (array $charge): array => [
            $charge['business_date'],
            Carbon::parse($charge['occurred_at'])->format('g:i A'),
            $charge['category'] === 'ProductPurchase' ? 'Compra de producto' : 'Préstamo/adelanto',
            $charge['description'] ?? '',
            $charge['amount'],
            $charge['status'] === 'Active' ? 'Activo' : 'Anulado',
            $charge['voided_by']['name'] ?? '',
            isset($charge['voided_at']) ? Carbon::parse($charge['voided_at'])->format('Y-m-d g:i A') : '',
            $charge['void_reason'] ?? '',
        ], $this->report['payroll_charges'] ?? []);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
