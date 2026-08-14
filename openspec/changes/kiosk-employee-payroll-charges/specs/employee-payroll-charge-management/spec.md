## ADDED Requirements

### Requirement: Persistencia auditable e inmutable de cargos

El sistema SHALL persistir cada compra o préstamo confirmado como un `EmployeePayrollCharge` dedicado, separado de `EmployeeAdjustment`, con UUID público, UUID de idempotencia, empresa, empleado, categoría, monto, descripción, fecha de negocio, instante, origen y estado.

**Business Rules:**
- El monto SHALL ser positivo y la empresa del cargo SHALL coincidir con la empresa del empleado.
- `business_date` SHALL usar la fecha local de la empresa y determinar el periodo de nómina.
- Un cargo creado SHALL iniciar en estado `Active` y origen `Kiosk`.
- Monto, categoría, empresa, empleado, fecha e instante NO SHALL editarse después de crear el registro.
- Los cargos NO SHALL convertirse ni duplicarse como `EmployeeAdjustment`.
- Los cargos NO SHALL eliminarse físicamente.

#### Scenario: Cargo conserva todos los datos de auditoría
- **WHEN** el quiosco confirma un préstamo válido
- **THEN** la fila persiste empresa, empleado, categoría Loan, monto, fecha local, instante, UUIDs, origen Kiosk y estado Active

#### Scenario: No se crea ajuste manual paralelo
- **WHEN** se crea un cargo de quiosco
- **THEN** no se crea ninguna fila en `employee_adjustments`

### Requirement: Consulta administrativa por empleado y periodo

El reporte individual SHALL suministrar a usuarios autorizados el detalle de cargos del empleado dentro del periodo consultado, incluyendo cargos activos y anulados para auditoría.

**Authorization:**
- `admin` SHALL consultar únicamente cargos de empleados de su propia empresa.
- `super-admin` SHALL consultar cargos de cualquier empresa dentro del contexto seleccionado.
- `employee` NO SHALL acceder al detalle administrativo ni a endpoints de gestión.
- Toda consulta SHALL filtrar explícitamente por empresa además de empleado y periodo.

#### Scenario: Admin consulta cargos de su empresa
- **WHEN** un admin abre el reporte individual de una trabajadora de su empresa
- **THEN** recibe los cargos del periodo de esa trabajadora y no datos de otras empresas

#### Scenario: Admin intenta consultar cross-company
- **WHEN** un admin intenta abrir cargos de un empleado de otra empresa mediante IDs manipulados
- **THEN** el acceso es rechazado sin revelar existencia ni detalle financiero

#### Scenario: Empleado intenta consultar detalle
- **WHEN** un usuario con rol employee llama la ruta administrativa de cargos
- **THEN** el acceso es denegado

### Requirement: Anulación administrativa con motivo

Solo un `admin` autorizado o `super-admin` SHALL poder transicionar un cargo `Active` a `Voided`. La anulación SHALL exigir un motivo y registrar `voided_by` y `voided_at`, sin cambiar los datos originales.

**Business Rules:**
- El motivo SHALL ser texto plano no vacío y tener máximo 255 caracteres.
- Anular un cargo ya anulado SHALL ser idempotente y NO SHALL reemplazar actor, fecha ni motivo originales.
- El cargo anulado SHALL dejar de afectar reportes regenerados inmediatamente.
- No SHALL existir endpoint administrativo de hard delete o edición monetaria.

**Authorization:**
- `admin` SHALL anular solo cargos de su empresa.
- `super-admin` SHALL anular cargos de cualquier empresa dentro del contexto autorizado.
- `employee` y guest NO SHALL anular cargos.

#### Scenario: Admin anula un cargo de su empresa
- **WHEN** un admin anula un cargo activo con motivo "Registro duplicado"
- **THEN** el estado cambia a Voided y se registran su usuario, el instante y el motivo
- **AND** monto, categoría, empresa, empleado y fecha permanecen iguales

#### Scenario: Anulación cross-company es rechazada
- **WHEN** un admin intenta anular un cargo de otra empresa
- **THEN** la operación es rechazada y el cargo permanece Active

#### Scenario: Guest no puede anular
- **WHEN** una sesión pública de quiosco intenta llamar la ruta de anulación
- **THEN** el acceso es denegado

#### Scenario: Repetir anulación conserva auditoría original
- **WHEN** se reintenta anular un cargo ya Voided con otro motivo
- **THEN** la respuesta es idempotente y los campos de la primera anulación no cambian
