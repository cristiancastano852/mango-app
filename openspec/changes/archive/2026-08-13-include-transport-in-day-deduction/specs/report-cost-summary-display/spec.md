## ADDED Requirements

### Requirement: Presentar el desglose del descuento diario combinado

La vista del reporte individual, el PDF y el Excel SHALL mostrar el mismo descuento diario combinado y SHALL permitir identificar cuánto corresponde al salario diario y cuánto al auxilio diario.

**Business Rules:**
- El preview "Descontar días" SHALL mostrar el monto combinado que se restará.
- La fila "Descuento por días" SHALL usar `deducted_days × day_deduction_value` y mostrar `day_deduction` como monto negativo.
- Cuando `transport_day_deduction_value > 0`, la presentación SHALL indicar el desglose salario diario + auxilio diario.
- Cuando el componente de auxilio sea `0`, la presentación SHALL conservar una forma equivalente a la actual sin un desglose de auxilio innecesario.
- Pantalla, PDF y Excel SHALL mostrar montos consistentes con `cost_summary`.

**Authorization:**
- La presentación SHALL reutilizar los datos ya autorizados y scopeados del reporte individual.
- No SHALL persistir información adicional ni exponer configuración de otra compañía.

#### Scenario: Vista muestra descuento combinado con desglose
- **WHEN** un empleado mensual elegible tiene un día descontado con salario diario `58363` y auxilio diario `8303.17`
- **THEN** el preview y la fila de descuento muestran un total diario de `66666.17`
- **AND** la vista identifica `58363` como salario y `8303.17` como auxilio

#### Scenario: PDF y Excel coinciden con la vista
- **WHEN** se exporta el mismo reporte a PDF o Excel
- **THEN** ambos exports muestran la cantidad de días, el valor diario combinado, el desglose y el descuento total de `cost_summary`

#### Scenario: Sin auxilio no muestra desglose adicional
- **WHEN** el componente diario de auxilio es `0`
- **THEN** la fila muestra el descuento basado en `normal_day_value`
- **AND** no añade una referencia de auxilio en cero
