## ADDED Requirements

### Requirement: Presentar compras y préstamos sin saturar el resumen de costos

La vista del reporte individual, el PDF y el Excel SHALL mostrar los cargos del periodo como una sola fila agregada "Compras y préstamos" después del neto, sin insertar una fila principal por cada movimiento. La fila SHALL mostrar el conteo total y monto negativo y SHALL permitir identificar los subtotales de productos y préstamos.

**Business Rules:**
- La fila agregada SHALL ocultarse cuando no haya cargos activos en el periodo.
- En pantalla, una línea secundaria SHALL mostrar `Productos: N · $X` y `Préstamos: N · $Y` para categorías con datos.
- En pantalla, el detalle SHALL estar en una sección plegable "Movimientos del periodo" con fecha, categoría, descripción, monto, estado y acciones autorizadas.
- El detalle SHALL distinguir visualmente cargos anulados y NO SHALL contarlos en la fila agregada.
- PDF SHALL colocar el detalle después del resumen; Excel SHALL colocarlo en una hoja dedicada.
- Los montos SHALL provenir de `cost_summary`; la presentación NO SHALL recalcular valores financieros.

**Authorization:**
- La vista SHALL reutilizar la autorización y datos tenant-scoped del reporte individual.
- La acción de anular SHALL mostrarse solo a `admin` de la empresa correspondiente y `super-admin` autorizado.
- `employee` NO SHALL acceder al detalle administrativo por esta presentación.

#### Scenario: Resumen agrega varios movimientos
- **WHEN** el periodo tiene dos compras activas por 10000 y 15000 y un préstamo activo por 100000
- **THEN** aparece una sola fila "Compras y préstamos (3)" por -125000
- **AND** el desglose muestra Productos 2 por 25000 y Préstamos 1 por 100000

#### Scenario: Detalle permanece secundario
- **WHEN** el periodo contiene diez cargos
- **THEN** la tabla principal conserva una sola fila agregada
- **AND** los diez movimientos están disponibles en la sección plegable

#### Scenario: Cargo anulado no altera el agregado
- **WHEN** uno de los cargos del periodo está Voided
- **THEN** el cargo se muestra como anulado en detalle pero no incrementa conteo ni monto de la fila agregada

#### Scenario: Sin cargos no muestra ruido visual
- **WHEN** no hay cargos activos ni anulados en el periodo
- **THEN** no aparece la fila agregada ni una sección vacía de movimientos

#### Scenario: Vista responsive conserva confirmación de montos
- **WHEN** el reporte se abre en viewport móvil o tablet
- **THEN** total, subtotales, estados y acción autorizada siguen legibles sin scroll horizontal obligatorio
