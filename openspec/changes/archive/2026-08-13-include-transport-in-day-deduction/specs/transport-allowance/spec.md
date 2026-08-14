## ADDED Requirements

### Requirement: Participación diaria del auxilio en el descuento manual por días

El auxilio de transporte mensual de la compañía SHALL aportar un valor diario al descuento manual por días del reporte individual únicamente para empleados mensuales elegibles.

**Business Rules:**
- El valor diario SHALL usar el divisor del mes comercial configurado, independientemente de que el reporte sea quincenal, mensual o personalizado.
- La elegibilidad SHALL requerir simultáneamente `salary_type = monthly` y `receives_transport_allowance = true`.
- El auxilio del periodo devengado SHALL conservar su prorrateo y presentación actuales; esta participación diaria solo afecta el descuento post-neto.
- Empleados `hourly`, empleados mensuales con el flag apagado y compañías con auxilio `0` SHALL tener componente diario `0`.

**Authorization:**
- El cálculo SHALL utilizar el auxilio de la compañía del empleado ya resuelta por el reporte.
- Un `admin` NO SHALL utilizar ni exponer el auxilio configurado por otra compañía.

#### Scenario: La quincena usa el valor diario mensual
- **WHEN** el auxilio mensual de la compañía es `249095` y un empleado mensual elegible tiene un día descontado en una quincena
- **THEN** el componente diario del descuento es `round(249095 / 30, 2)`
- **AND** no se divide nuevamente el auxilio de la quincena por un divisor calendario

#### Scenario: Rango personalizado conserva el mismo valor diario
- **WHEN** el mismo empleado tiene un día descontado en un rango personalizado
- **THEN** el componente diario sigue siendo `round(transport_allowance / 30, 2)`

#### Scenario: Empleado no elegible no descuenta auxilio
- **WHEN** el empleado es `hourly` o tiene `receives_transport_allowance = false`
- **THEN** el componente diario de auxilio del descuento es `0`
