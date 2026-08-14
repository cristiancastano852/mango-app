## MODIFIED Requirements

### Requirement: Aplicación de ajustes en el reporte individual después del neto a pagar

El reporte individual SHALL sumar los ajustes cuya `date` cae dentro del periodo consultado y aplicarlos después del neto a pagar, sin afectar la base de seguridad social. El sistema SHALL calcular `final_pay = net_pay + bonus_total − deduction_total − day_deduction − payroll_charge_total`, donde `bonus_total` es la suma de los ajustes `Bonus` del periodo, `deduction_total` la suma de los ajustes `Deduction`, `day_deduction` el descuento combinado por días y `payroll_charge_total` la suma de compras y préstamos activos del quiosco.

El `cost_summary` SHALL exponer `bonus_total`, `deduction_total`, `day_deduction`, `payroll_charge_total` y `final_pay`, junto con el detalle de los ajustes y cargos del periodo. Los conceptos post-neto NO SHALL modificar `total`, `social_security_base`, `health_deduction`, `pension_deduction` ni `net_pay`.

La vista del reporte individual, el export PDF y el export Excel SHALL mostrar, debajo del neto a pagar, las bonificaciones, deducciones manuales, descuento por días, compras y préstamos y total final a pagar, ocultando las filas sin datos según las reglas de presentación de cada concepto.

#### Scenario: Ajustes y cargos modifican el total final

- **WHEN** el neto a pagar es 1000000, hay Bonus de 100000, Deduction de 50000, day_deduction de 20000 y payroll_charge_total de 125000
- **THEN** `final_pay` es 905000
- **AND** `net_pay`, `health_deduction` y `pension_deduction` no cambian

#### Scenario: Ajustes fuera del periodo no se aplican

- **WHEN** un ajuste tiene `date` fuera del rango del reporte
- **THEN** ese ajuste no se incluye en `bonus_total` ni en `deduction_total`

#### Scenario: Sin conceptos post-neto el total final iguala el neto

- **WHEN** no hay ajustes, descuento por días ni cargos de quiosco en el periodo
- **THEN** `bonus_total`, `deduction_total`, `day_deduction` y `payroll_charge_total` son 0
- **AND** `final_pay` es igual a `net_pay`

#### Scenario: Exports muestran el total final

- **WHEN** un admin exporta el reporte individual a Excel o PDF y hay ajustes o cargos en el periodo
- **THEN** el archivo incluye los conceptos post-neto aplicables y el total final a pagar

#### Scenario: Cargos no se confunden con ajustes manuales

- **WHEN** existen un ajuste Deduction y un cargo de quiosco en el mismo periodo
- **THEN** `deduction_total` contiene solo el ajuste manual
- **AND** `payroll_charge_total` contiene solo el cargo de quiosco
