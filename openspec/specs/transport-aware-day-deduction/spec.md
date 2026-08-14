# transport-aware-day-deduction Specification

## Purpose

Define el cálculo del descuento manual por días en el reporte individual cuando un empleado mensual elegible recibe auxilio de transporte, manteniendo la resta post-neto y exponiendo un desglose auditable.

## Requirements

### Requirement: Descuento diario combinado con auxilio de transporte

El reporte individual SHALL calcular el descuento manual por días como la suma del valor salarial diario y el valor diario elegible del auxilio de transporte, y SHALL aplicarlo como resta plana después del neto.

**Business Rules:**
- `salary_day_value` SHALL ser `employees.normal_day_value`.
- `transport_day_value` SHALL ser `round(surcharge_rules.transport_allowance / config('payroll.commercial_month_days'), 2)` solo cuando el empleado sea `monthly` y `receives_transport_allowance = true`; en cualquier otro caso SHALL ser `0`.
- `day_deduction_value` SHALL ser `salary_day_value + transport_day_value`.
- `day_deduction` SHALL ser `deducted_days × day_deduction_value`, con montos redondeados a dos decimales.
- El cálculo SHALL exponer los valores y subtotales salarial, de auxilio y combinado para presentación y auditoría.
- La cantidad de días SHALL conservar la resolución existente request → decisión guardada → `0` y la persistencia al exportar.

**Authorization:**
- `admin` SHALL calcular el descuento solo para empleados de su compañía.
- `super-admin` SHALL conservar el acceso existente al reporte individual.
- `employee` SHALL continuar sin acceso al reporte administrativo.

#### Scenario: Empleado mensual con auxilio descuenta ambos componentes
- **WHEN** un empleado `monthly` con auxilio tiene `normal_day_value = 58363`, el auxilio mensual es `249095` y se descuenta `1` día
- **THEN** el valor diario de auxilio es `8303.17`
- **AND** el valor diario combinado es `66666.17`
- **AND** `final_pay` disminuye en `66666.17`

#### Scenario: Varios días multiplican el valor combinado
- **WHEN** el valor diario salarial es `50000`, el valor diario de auxilio es `8000` y se descuentan `2` días
- **THEN** el descuento salarial es `100000`
- **AND** el descuento de auxilio es `16000`
- **AND** el descuento combinado es `116000`

#### Scenario: Empleado mensual sin auxilio conserva descuento salarial
- **WHEN** un empleado `monthly` tiene `receives_transport_allowance = false` y se descuentan días
- **THEN** el valor diario de auxilio es `0`
- **AND** el descuento combinado usa únicamente `normal_day_value`

#### Scenario: Empleado por horas no descuenta auxilio
- **WHEN** un empleado `hourly` tiene días descontados
- **THEN** el valor diario de auxilio es `0` sin importar el flag del empleado
- **AND** el descuento combinado usa únicamente `normal_day_value`

#### Scenario: Cero días no produce descuento
- **WHEN** `deducted_days = 0`
- **THEN** los subtotales salarial, de auxilio y combinado son `0`
- **AND** `final_pay` no cambia por esta funcionalidad

### Requirement: El descuento combinado no modifica devengado ni seguridad social

El componente de auxilio incluido en el descuento manual SHALL aplicarse después del neto y NO SHALL modificar `base`, `transport_allowance`, `total`, `social_security_base`, `health_deduction`, `pension_deduction` ni `net_pay`.

**Business Rules:**
- Solo `day_deduction` y `final_pay` SHALL cambiar al variar `deducted_days`.
- Bonos y deducciones manuales SHALL conservar el orden actual respecto al descuento por días.

**Authorization:**
- Se SHALL reutilizar la autorización y el aislamiento multi-tenant del reporte individual existente.

#### Scenario: IBC y aportes permanecen iguales
- **WHEN** se comparan dos reportes idénticos de un empleado mensual con auxilio, uno con `deducted_days = 0` y otro con `deducted_days = 1`
- **THEN** ambos reportes tienen el mismo total devengado, IBC, salud, pensión y neto
- **AND** el segundo reporte tiene un `final_pay` menor por el descuento diario combinado

### Requirement: Persistencia compatible de la decisión

El sistema SHALL continuar persistiendo únicamente `deducted_days` por empleado y periodo, sin congelar los valores monetarios salarial, de auxilio o combinado.

**Business Rules:**
- No SHALL requerirse migración ni nuevas columnas.
- Al regenerar un reporte, los montos SHALL recalcularse usando la configuración vigente y la elegibilidad actual del empleado.

**Authorization:**
- La persistencia SHALL conservar el `company_id` del empleado y las restricciones cross-company existentes.

#### Scenario: Exportar conserva solo la cantidad de días
- **WHEN** un admin exporta un reporte con descuento combinado
- **THEN** `day_deduction_decisions` guarda la cantidad efectiva de días
- **AND** no se persisten los valores monetarios del descuento
