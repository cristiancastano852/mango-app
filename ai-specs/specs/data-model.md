# Data Model — Mango App

## companies
- id, name, slug (unique), logo (nullable), timezone (default: America/Bogota), country (default: CO)
- settings (jsonb nullable), onboarding_completed (boolean, default: false), subscription_plan (default: free), trial_ends_at (nullable)
- timestamps

## users
- id, company_id (nullable → companies), name, email (unique), email_verified_at (nullable)
- password, avatar (nullable), phone (nullable), is_active (boolean, default: true)
- remember_token, timestamps

## employees
- id, user_id → users, company_id → companies
- department_id (nullable → departments), position_id (nullable → positions)
- employee_code (nullable), document_number (string 50, nullable), hire_date (date nullable), hourly_rate (decimal 10,2 nullable) — valor hora usado para recargos y extras en ambos modos
- monthly_base_salary (decimal 10,2 nullable) — salario base mensual; obligatorio cuando salary_type = monthly
- salary_type (default: hourly) — `hourly` (cálculo por horas) | `monthly` (salario base fijo), schedule_id (nullable → schedules), location_id (nullable → locations)
- dominical_payment_mode (string, default hour) — `hour` (recargo dominical por hora) | `day` (recargo plano por dominical); sembrado del default de la compañía al crear
- normal_day_value (decimal 12,2, default 0) — valor del día normal; en modo `day` el recargo dominical/festivo = valor × sunday_holiday%; sembrado del default de la compañía
- holiday_payment_mode (string, default hour) — `hour` | `day`; modo de pago festivo (los festivos siempre se pagan, no editables); sembrado del default de la compañía
- timestamps
- indexes: company_id, (company_id, user_id)
- unique: (document_number, company_id)

## time_entries
- id, employee_id → employees, company_id → companies
- date (date), clock_in (timestamp nullable), clock_out (timestamp nullable)
- gross_hours (decimal 5,2 default 0), break_hours (decimal 5,2 default 0), net_hours (decimal 5,2 default 0)
- regular_hours, night_hours (decimal 5,2 default 0) — semana
- dominical_hours, night_dominical_hours (decimal 5,2 default 0) — día dominical configurable (renombrados desde sunday_holiday_hours / night_sunday_hours)
- holiday_hours, night_holiday_hours (decimal 5,2 default 0) — festivo, separado del dominical (festivo siempre paga)
- overtime_day_hours, overtime_night_hours (decimal 5,2 default 0) — extra semana
- overtime_day_dominical_hours, overtime_night_dominical_hours (decimal 5,2 default 0) — extra dominical (renombrados desde overtime_*_sunday_hours)
- overtime_day_holiday_hours, overtime_night_holiday_hours (decimal 5,2 default 0) — extra festivo
- la suma de los 12 buckets = net_hours
- status (string, default: pending) — valores persistidos: pending (creado/clock-in), calculated (tras CalculateWorkHours), edited (tras RecalculateTimeEntry)
- edited_by (nullable → users), edit_reason (text nullable), pin_verified (boolean default false)
- timestamps, deleted_at (soft deletes)
- active_marker (tinyint generado: 1 si activo / NULL si eliminado)
- unique: (employee_id, date, active_marker) — garantiza 1 registro activo por empleado/día a nivel BD y permite recrear tras soft-delete
- indexes: company_id, (company_id, date), (company_id, employee_id)

## breaks
- id, time_entry_id → time_entries, employee_id → employees, company_id → companies
- break_type_id → break_types
- started_at (timestamp), ended_at (timestamp nullable), duration_minutes (int nullable)
- notes (text nullable), timestamps
- indexes: company_id, (company_id, employee_id)

## break_types
- id, company_id → companies, name, slug, icon (nullable), color (nullable)
- is_paid (boolean default false), max_duration_minutes (int nullable), max_per_day (int nullable)
- is_default (boolean default false), is_active (boolean default true)
- timestamps

## schedules
- id, company_id → companies, name
- start_time (time), end_time (time), break_duration (int default 60)
- days_of_week (jsonb, default [1,2,3,4,5]) — Carbon: 0=Dom, 1=Lun, 2=Mar, 3=Mié, 4=Jue, 5=Vie, 6=Sáb
- timestamps

## departments
- id, company_id → companies, name, timestamps

## positions
- id, company_id → companies, department_id → departments, name, timestamps

## locations
- id, company_id → companies, name, address (nullable)
- latitude (decimal 10,8 nullable), longitude (decimal 11,8 nullable)
- timestamps

## surcharge_rules
- id, company_id → companies (unique)
- night_surcharge (decimal 5,2 default 35), overtime_day (decimal 5,2 default 25)
- overtime_night (decimal 5,2 default 75), sunday_holiday (decimal 5,2 default 75)
- overtime_day_sunday (decimal 5,2 default 100), overtime_night_sunday (decimal 5,2 default 150)
- night_sunday (decimal 5,2 default 110), max_weekly_hours (int default 42), max_daily_hours (int default 8)
- overtime_accrual_mode (string default 'daily') — cómo se acumula/liquida el overtime: `daily` (doble trigger diario/semanal, comportamiento actual) | `weekly` (solo tope semanal; el extra se liquida en la quincena que contiene el domingo de cada semana ISO)
- pay_overtime_by_default (boolean default true) — criterio general: pagar horas extra en dinero (true) o compensarlas con tiempo (false)
- night_start_time (time, default '21:00'), night_end_time (time, default '06:00')
- default_monthly_salary (decimal 10,2, default SMLV) — salario base mensual por defecto para empleados nuevos; sembrado con el SMLV vigente, editable por admin
- default_hourly_rate (decimal 10,2, default round(SMLV/220)) — valor hora por defecto para empleados nuevos; derivado del SMLV con divisor 220 al sembrar, editable por admin
- transport_allowance (decimal 10,2) — auxilio de transporte mensual por defecto
- dominical_weekday (tinyint, default 0) — día de la semana que recibe el recargo dominical (0=Dom … 6=Sáb); solo empresa
- pay_dominical_by_default (boolean default true) — pagar el recargo dominical DIURNO por defecto; si false el dominical diurno se trata como día normal (los festivos siempre pagan). Tras configurable-premium-surcharge-toggles solo afecta el diurno
- pay_night_dominical (boolean default true) — si false, las horas nocturnas dominicales se pagan como nocturno normal (`night`); sembrado desde pay_dominical_by_default en la migración
- pay_night_holiday (boolean default true) — si false, las horas nocturnas festivas se pagan como nocturno normal (`night`)
- pay_overtime_dominical (boolean default true) — si false, las horas extra dominicales (diurnas/nocturnas) se pagan como extra normal; sembrado desde pay_dominical_by_default en la migración
- pay_overtime_holiday (boolean default true) — si false, las horas extra festivas (diurnas/nocturnas) se pagan como extra normal
- default_dominical_payment_mode (string default hour) — modo de pago dominical por defecto (`hour`|`day`); siembra a employees
- default_normal_day_value (decimal 12,2 default 0) — valor del día normal por defecto; siembra a employees (el recargo dominical/festivo en modo `day` aplica sunday_holiday% sobre este valor)
- default_holiday_payment_mode (string default hour) — modo de pago festivo por defecto (`hour`|`day`); siembra a employees
- timestamps

## overtime_payment_decisions
- id, company_id → companies, employee_id (nullable → employees) — NULL = decisión del reporte de empresa; lleno = decisión por empleado
- start_date (date), end_date (date) — periodo resuelto del reporte
- pay_overtime (boolean) — si las horas extra se pagan en ese desprendible
- exported_by (nullable → users), exported_at (timestamp nullable)
- timestamps
- unique: (company_id, employee_id, start_date, end_date) → upsert al exportar (gana la última)
- indexes: (company_id, employee_id)

## dominical_payment_decisions
- id, company_id → companies, employee_id (NOT NULL → employees) — decisión por empleado; el reporte de empresa la resuelve por empleado (no hay decisión a nivel empresa)
- start_date (date), end_date (date) — periodo resuelto del reporte
- payable_count (unsignedInteger nullable) — cuántos dominicales pagar (K); NULL = todos los trabajados. Solo aplica en modo `day`
- exported_by (nullable → users), exported_at (timestamp nullable)
- timestamps
- unique: (company_id, employee_id, start_date, end_date) → upsert al exportar el reporte de empleado (gana la última)
- indexes: (company_id, employee_id)

## employee_adjustments
- id, company_id → companies, employee_id → employees
- date (date) — define en qué periodo del reporte cae el ajuste
- type (string) — `Bonus` (suma) | `Deduction` (resta: préstamo/adelanto/descuento)
- amount (decimal 12,2) — monto positivo; el signo lo determina `type`
- concept (string nullable) — etiqueta corta opcional ("Préstamo", "Bono productividad"…)
- note (text nullable), created_by (nullable → users), timestamps
- indexes: (company_id, employee_id, date)
- Se aplican en el reporte individual DESPUÉS del neto a pagar (no afectan la base de seguridad social): final_pay = net_pay + Σ Bonus − Σ Deduction. Monto manual por periodo (sin saldo acumulado).

## employee_payroll_charges
- id, public_uuid (UUID unique), submission_uuid (UUID unique de idempotencia)
- company_id → companies y employee_id → employees con borrado restringido para conservar auditoría
- category (string) — `ProductPurchase` | `Loan`
- amount (decimal 12,2, positivo), description (string nullable)
- business_date (date local de empresa) — determina la quincena; occurred_at (timestamp) — instante exacto
- source (string, default `Kiosk`), status (string, default `Active`: `Active` | `Voided`)
- voided_by (nullable → users), voided_at (timestamp nullable), void_reason (string nullable), timestamps
- indexes: unique(public_uuid), unique(submission_uuid), (company_id, employee_id, status, business_date), (company_id, status, business_date)
- Los campos financieros originales son inmutables y no se eliminan físicamente. `Voided` conserva auditoría y deja de afectar el reporte.
- Los cargos se aplican completos DESPUÉS del neto, separados de `employee_adjustments`, y no afectan IBC, salud ni pensión.

## holidays
- id, company_id → companies, name, date (date)
- is_recurring (boolean default false), country (default: CO)
- timestamps

## Multi-tenancy
Todas las tablas tienen `company_id` excepto `companies`.
Users de `super-admin` tienen `company_id = null`.
El trait `BelongsToCompany` aplica `CompanyScope` como global scope en todos los modelos.
