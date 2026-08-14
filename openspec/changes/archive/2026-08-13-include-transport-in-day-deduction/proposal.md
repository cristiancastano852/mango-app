## Why

El descuento manual por días del reporte individual resta actualmente solo `employees.normal_day_value`, aunque un día no trabajado también debe descontar la porción diaria del auxilio de transporte para empleados mensuales que lo reciben. Esto deja el pago final sobrestimado y hace que el preview, la vista y los exports muestren un valor diario incompleto.

## What Changes

- El valor diario del descuento combinará `normal_day_value` con `surcharge_rules.transport_allowance / 30` cuando el empleado sea `monthly` y tenga `receives_transport_allowance = true`.
- Empleados `hourly` y empleados mensuales sin auxilio conservarán el descuento basado únicamente en `normal_day_value`.
- El descuento combinado seguirá siendo una resta plana post-neto: no modificará el total devengado, el IBC, salud, pensión ni el auxilio del periodo mostrado como devengado.
- El resumen del reporte, el preview, PDF y Excel mostrarán el valor diario combinado y un desglose auditable de salario diario y auxilio diario.
- La decisión persistida continuará almacenando solo `deducted_days`; los montos se recalcularán con la configuración vigente al generar el reporte.

## Capabilities

### New Capabilities
- `transport-aware-day-deduction`: Cálculo del descuento post-neto por día usando salario diario más auxilio diario para empleados elegibles, con desglose consistente en pantalla y exports.

### Modified Capabilities
- `transport-allowance`: El auxilio mensual configurable aporta una fracción diaria al descuento manual por días solo para empleados mensuales elegibles.
- `report-cost-summary-display`: El resumen individual, PDF y Excel presentan el descuento diario combinado y su desglose de salario y auxilio.

## Non-goals

- No reducir el salario base del periodo, el auxilio devengado, el IBC ni las deducciones de salud/pensión.
- No implementar novedades, ausencias justificadas/injustificadas ni detección automática de días esperados.
- No cambiar la persistencia de `day_deduction_decisions`, admitir días fraccionados ni aplicar el descuento al reporte de empresa.
- No cambiar el acceso existente a reportes ni introducir nuevas pantallas o rutas.

## Impact

- **Dominio:** TimeTracking, en la composición de costos del reporte individual.
- **Backend:** `GenerateEmployeeReport` calculará el componente diario elegible del auxilio y `CalculateReportCosts` expondrá el desglose del descuento combinado.
- **Frontend y exports:** `Reports/Employee.vue`, traducciones, `EmployeeReportExport` y `exports/employee-report` mostrarán el mismo cálculo y desglose.
- **Persistencia:** no requiere migración; `day_deduction_decisions` mantiene únicamente la cantidad de días.
- **Multi-tenancy:** usa `SurchargeRule` y `Employee` ya resueltos para la compañía del reporte; no agrega consultas ni datos cross-company.
- **Roles:** conserva el acceso actual de `admin` sobre su compañía y `super-admin`; `employee` continúa sin acceso al reporte administrativo.
- **Dependencias:** no agrega ni actualiza paquetes.
