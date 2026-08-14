## ADDED Requirements

### Requirement: Selección de cargos activos por periodo y empresa

El reporte individual SHALL seleccionar únicamente cargos `Active` cuya `business_date` esté incluida entre las fechas inicial y final del periodo, para el empleado y empresa autorizados. Los límites SHALL ser inclusivos y se evaluarán con la fecha de negocio de la empresa.

**Business Rules:**
- Cargos Voided o fuera del periodo NO SHALL afectar totales.
- La consulta SHALL filtrar por `company_id` incluso cuando el ID del empleado sea conocido.
- Un préstamo SHALL descontarse completo en la quincena donde cae su fecha; no SHALL dividirse ni trasladarse automáticamente.

#### Scenario: Cargo dentro del periodo se agrega
- **WHEN** existe una compra Active con `business_date` dentro del rango inclusivo
- **THEN** su monto se incluye en total, conteo y subtotal ProductPurchase

#### Scenario: Cargo anulado no se agrega
- **WHEN** un cargo del periodo tiene estado Voided
- **THEN** aparece solo en el detalle de auditoría y aporta cero al total de nómina

#### Scenario: Préstamo no se divide en cuotas
- **WHEN** existe un préstamo Active de 300000 dentro de la quincena
- **THEN** `payroll_charge_total` incluye 300000 completos en esa quincena y cero en la siguiente

### Requirement: Aplicación post-neto sin modificar aportes

El sistema SHALL exponer `payroll_charge_total`, conteo y subtotales por categoría y SHALL restar el total del `final_pay` después de calcular devengado, IBC, salud, pensión y neto. Los cargos NO SHALL modificar `total`, `social_security_base`, `health_deduction`, `pension_deduction` ni `net_pay`.

#### Scenario: Compra y préstamo reducen el pago final
- **WHEN** `net_pay` es 1000000, bonos 100000, deducciones manuales 50000, descuento por días 20000, compras 25000 y préstamos 100000
- **THEN** `payroll_charge_total` es 125000 y `final_pay` es 905000
- **AND** IBC, salud, pensión y net_pay son iguales a los calculados antes de los cargos

#### Scenario: Pago final puede ser negativo
- **WHEN** el total de deducciones post-neto supera el neto más bonificaciones
- **THEN** `final_pay` conserva el valor negativo y el reporte no bloquea su visualización ni exportación

#### Scenario: Sin cargos conserva cálculo existente
- **WHEN** no hay cargos Active en el periodo
- **THEN** `payroll_charge_total`, conteos y subtotales son cero y el resto del cálculo no cambia

### Requirement: Reporte visible aun sin jornadas

Los cargos del periodo SHALL contar como datos de reporte. Un empleado sin jornadas u horas calculadas pero con cargos SHALL poder abrir el reporte individual y ver los movimientos y el pago final resultante.

#### Scenario: Empleado hourly sin turnos pero con préstamo
- **WHEN** un empleado hourly no tiene jornadas en el periodo pero tiene un préstamo Active
- **THEN** el reporte no muestra el estado vacío
- **AND** presenta el préstamo, `payroll_charge_total` y el `final_pay` correspondiente

### Requirement: Consistencia entre pantalla, PDF y Excel

La vista individual, el PDF y el Excel SHALL usar los mismos totales de cargos calculados por el reporte. El PDF SHALL incluir resumen y detalle; el Excel SHALL incluir el resumen y una hoja dedicada con los movimientos del periodo.

#### Scenario: Exports coinciden con la pantalla
- **WHEN** un periodo contiene compras y préstamos activos y se exporta a PDF y Excel
- **THEN** pantalla, PDF y Excel muestran el mismo total y subtotales por categoría
- **AND** los movimientos detallados contienen fecha, categoría, descripción, monto y estado

#### Scenario: Anulación se refleja al regenerar exports
- **WHEN** un cargo se anula y luego se regeneran el reporte, PDF y Excel
- **THEN** los tres excluyen su monto de los totales y conservan el movimiento anulado en el detalle de auditoría

### Requirement: Autorización y multi-tenancy del cálculo

La agregación SHALL reutilizar la autorización del reporte individual: `admin` sobre su empresa y `super-admin` dentro del contexto seleccionado. Un `employee` no SHALL obtener nuevas rutas administrativas por esta capacidad.

#### Scenario: Dos empresas tienen cargos en las mismas fechas
- **WHEN** dos empresas tienen empleados y cargos con fechas coincidentes
- **THEN** el reporte de una empresa agrega exclusivamente los cargos de su `company_id`
