## Context

El reporte individual ya resuelve `deducted_days` por periodo y pasa `employees.normal_day_value` a `CalculateReportCosts`. Allí se calcula una resta plana post-neto, se expone en `cost_summary` y se presenta de forma consistente en Vue, PDF y Excel. Por separado, `GenerateEmployeeReport` ya determina si el empleado recibe auxilio y prorratea `surcharge_rules.transport_allowance` por el mes comercial.

El cambio debe corregir el valor diario sin convertir la funcionalidad express en un sistema completo de ausencias. El acuerdo funcional es conservar intactos el total devengado, el auxilio del periodo, el IBC y salud/pensión, y restar al final salario diario más auxilio diario.

## Goals / Non-Goals

**Goals:**
- Calcular un componente diario de auxilio para empleados `monthly` elegibles usando el divisor comercial configurado.
- Sumar ese componente a `normal_day_value` antes de calcular el descuento post-neto.
- Exponer el desglose salarial y de auxilio para que pantalla y exports sean auditables.
- Mantener el patrón actual de resolución y persistencia de la cantidad de días.
- Cubrir explícitamente empleados con auxilio, sin auxilio y `hourly`.

**Non-Goals:**
- Reducir conceptos del devengado o recalcular seguridad social.
- Detectar ausencias, validar días esperados o limitar los días al tamaño del periodo.
- Cambiar tablas, rutas, Form Requests, autorización o reporte de empresa.
- Reemplazar `normal_day_value` por `monthly_base_salary / 30`.

## Decisions

### El componente de auxilio se calcula en `GenerateEmployeeReport`

`GenerateEmployeeReport` ya tiene el empleado, su `salary_type`, `receives_transport_allowance` y las reglas de su compañía. Allí calculará:

```text
transport_day_value = round(transport_allowance_monthly / commercial_month_days, 2)
```

El valor será `0` salvo que el empleado sea `monthly` y tenga el flag activo. Se usará `config('payroll.commercial_month_days')` en lugar de fijar `30`, preservando la fuente de verdad existente.

**Alternativa descartada:** dividir el auxilio prorrateado del periodo por los días del rango. Aunque suele producir el mismo resultado, exige transportar el conteo de días comerciales y añade casos especiales innecesarios.

### `CalculateReportCosts` conserva la resta post-neto y recibe ambos componentes

El calculador seguirá recibiendo el valor salarial diario existente y añadirá un parámetro opcional para el auxilio diario. Calculará:

```text
salary_day_deduction    = deducted_days × salary_day_value
transport_day_deduction = deducted_days × transport_day_value
day_deduction            = salary_day_deduction + transport_day_deduction
final_pay                = net_pay + bonus_total - deduction_total - day_deduction
```

Los valores monetarios se redondearán a dos decimales. `day_deduction_value` representará el valor diario combinado; se añadirán campos explícitos para los dos componentes y sus subtotales.

**Alternativa descartada:** pasar únicamente el valor combinado. Sería el cambio mínimo, pero ocultaría qué parte corresponde al auxilio y dificultaría auditar la vista y los exports.

### El descuento no altera devengado ni seguridad social

El auxilio completo del periodo seguirá apareciendo en `transport_allowance` y en `total`. El descuento combinado se mostrará después de `net_pay`, igual que hoy. `social_security_base`, `health_deduction` y `pension_deduction` deberán ser idénticos con y sin días descontados.

**Alternativa descartada:** reducir salario, auxilio e IBC antes del neto. Es contablemente más completo, pero corresponde al sistema de novedades documentado y produciría un resultado distinto al comportamiento acordado.

### La persistencia continúa guardando solo días

No se cambiará `day_deduction_decisions`. Al reabrir o exportar el reporte, los montos se recalcularán con `normal_day_value`, la elegibilidad y el auxilio vigente de la compañía.

### Presentación consistente y auditable

La vista, PDF y Excel mostrarán el valor diario combinado y, cuando exista componente de auxilio, indicarán el desglose `salario + auxilio`. Empleados no elegibles conservarán la presentación equivalente a la actual.

## Risks / Trade-offs

- **Cambio retroactivo por configuración:** modificar el auxilio de la compañía cambia reportes históricos regenerados → Se conserva porque las decisiones guardan días, no montos, igual que el diseño actual.
- **Más días que el periodo:** el sistema puede descontar más auxilio que el devengado del rango → Se mantiene el comportamiento sin límite del cambio original; una validación por días comerciales sería otro requisito.
- **Redondeo diario:** dividir valores mensuales no enteros puede producir diferencias de centavos frente a prorratear el total → Se redondea el valor diario a dos decimales antes de multiplicar para que el desglose `días × valor` cuadre exactamente.
- **Duplicidad visual:** el auxilio aparece en devengado y también dentro del descuento final → El desglose deja claro que se trata del componente retirado por los días no trabajados.

## Migration Plan

1. Desplegar el cálculo y los campos adicionales de `cost_summary` junto con los consumidores Vue/PDF/Excel.
2. No ejecutar migraciones ni backfills.
3. En rollback, retirar el parámetro y los campos de desglose; las decisiones persistidas siguen siendo compatibles porque solo contienen días.

## Open Questions

Ninguna para este alcance. El límite de días por periodo queda expresamente fuera del cambio.
