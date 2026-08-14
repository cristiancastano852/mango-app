## Context

El quiosco funciona en el subdominio del tenant, sin autenticación, y después del lookup guarda `kiosk_employee_id` y `kiosk_company_id` en sesión. Las acciones de asistencia reutilizan Actions de dominio y limpian la identidad después de cada operación. La interfaz ya tiene estados separados para documento, acciones y confirmación, pero no expira mientras la pantalla de acciones permanece abierta y el documento es la única prueba de identidad.

Los ajustes actuales (`EmployeeAdjustment`) son registros administrativos `Bonus`/`Deduction` que entran inmediatamente al reporte por fecha, admiten update y hard delete y carecen de origen, estado, anulación e idempotencia. Reutilizarlos directamente desde un endpoint público mezclaría el hecho financiero con el ajuste manual y produciría filas individuales ruidosas en el reporte.

Las decisiones de producto confirmadas son: aplicación automática sin aprobación, documento como única identificación, compras con monto y detalle opcional, préstamos completos en la misma quincena, anulación solo administrativa y aceptación de un pago final negativo.

## Goals / Non-Goals

**Goals:**
- Registrar compras y préstamos desde un flujo de quiosco claro, confirmado e idempotente.
- Mantener un registro financiero dedicado, tenant-scoped y auditable que nunca se elimine físicamente.
- Aplicar cargos activos por fecha al reporte individual después del neto, sin modificar IBC ni aportes.
- Presentar un resumen compacto y un detalle secundario que no sature la tabla de nómina.
- Permitir anulación administrativa con actor, fecha y motivo.
- Verificar el flujo visual completo en el quiosco desplegado usando datos controlados de prueba.

**Non-Goals:**
- PIN, aprobación previa, autorización de supervisor o autenticación de dispositivo.
- Catálogo, inventario, cantidades o precios de productos.
- Cartera, cuotas, saldo pendiente o traslado automático entre quincenas.
- Cierre inmutable de nómina o cambios en el reporte consolidado de empresa.
- Anulación o historial financiero desde el dispositivo compartido.

## Decisions

### Entidad dedicada `EmployeePayrollCharge`

Crear `employee_payroll_charges` en el dominio Employee como fuente de verdad separada de `employee_adjustments`.

Campos propuestos:

```text
id
public_uuid                  unique
submission_uuid              unique
company_id                   FK companies
employee_id                  FK employees
category                     ProductPurchase | Loan
amount                       decimal(12,2), positivo
description                  string nullable
business_date                date local de la empresa
occurred_at                  timestamp
source                       Kiosk
status                       Active | Voided
voided_by                    FK users nullable
voided_at                    timestamp nullable
void_reason                  string nullable
timestamps
```

Índices: `(company_id, employee_id, status, business_date)`, `(company_id, status, business_date)` y únicos para ambos UUID. La Action de quiosco asignará explícitamente empresa y empleado desde el contexto del servidor; no dependerá del autofill de `BelongsToCompany`, que requiere usuario autenticado.

**Alternativa descartada:** crear un `EmployeeAdjustment` directamente. Reduce código inicial, pero no ofrece idempotencia, anulación auditada, categoría estructurada ni separación entre cargos automáticos y ajustes manuales.

### Registro inmutable y anulación en lugar de edición/eliminación

Una operación confirmada no cambia monto, categoría, fecha ni empleado. Los errores se corrigen con transición `Active → Voided`, registrando admin, fecha y motivo. Los cargos anulados no afectan reportes, pero permanecen visibles en el detalle administrativo.

**Alternativa descartada:** `SoftDeletes`. Oculta el registro y no expresa quién anuló ni por qué.

### Fecha determinada por el servidor

`business_date` se deriva de `now()` en el timezone de la empresa y decide la quincena. El cliente no puede enviar fecha, empresa, empleado, estado, origen ni campos de auditoría. `occurred_at` conserva el instante exacto.

### Identidad de corta duración y una operación por lookup

Al lookup se guarda `kiosk_verified_at` y se emite un `submission_uuid` asociado en sesión a tenant y empleado. La creación exige que la identidad tenga como máximo 60 segundos, que el usuario siga activo y que el UUID coincida. Un lookup posterior invalida el intent anterior, reduciendo sustitución entre pestañas.

El éxito consume el intent y limpia toda identidad de quiosco. La restricción única de `submission_uuid` hace que reintentos del mismo payload devuelvan la operación existente sin crear un segundo cargo; reutilizar el UUID con otro payload devuelve conflicto.

**Riesgo aceptado:** conocer la cédula sigue permitiendo impersonar a una trabajadora. Los controles reducen errores y repetición, pero no prueban identidad.

### Rate limit y límites monetarios separados

La creación tendrá un limiter distinto de asistencia, basado al menos en tenant, documento/empleado e IP. El monto será COP entero desde UI, mayor que cero y no superior a `config('payroll.kiosk_charge_max_amount')`, con default inicial de 2.000.000 COP. La base conserva decimal(12,2) por coherencia monetaria, pero el Form Request rechaza fracciones.

### Flujo Vue dedicado dentro del quiosco

Mantener `Kiosk/Index.vue` como coordinador y extraer componentes si el tamaño lo justifica. Estados:

```text
document → actions → charge-category → charge-amount → charge-review → confirmation
```

La acción se ubica bajo un separador "Otros registros", independiente del estado de asistencia. Categoría se elige con dos tiles grandes. El monto usa teclado numérico, separación de miles en vivo y detalle opcional. La interfaz conserva el límite configurado sin anunciarlo, identifica claramente el campo como un valor en pesos y usa la palabra "pesos" en la revisión, confirmación y éxito en lugar del código COP. La revisión repite nombre, categoría, monto y quincena. El submit final se deshabilita mientras procesa. Éxito reutiliza el lenguaje visual verde, permanece visible hasta el reset automático o explícito y limpia la sesión; error confirma explícitamente que no se registró ningún descuento.

Agregar reset por inactividad en todas las pantallas identificadas, foco accesible, `role=status/alert`, controles mínimos de 48px y soporte `prefers-reduced-motion`.

### Aplicación directa y agregada al reporte

`GenerateEmployeeReport` consulta cargos por `company_id`, `employee_id`, `status=Active` y `business_date` inclusiva. Agrega en BD total y conteo por categoría y obtiene detalle ordenado por fecha/hora/id.

`CalculateReportCosts` recibe `payrollChargeTotal` y calcula:

```text
final_pay = net_pay
          + bonus_total
          - deduction_total
          - day_deduction
          - payroll_charge_total
```

Los cargos no alteran `total`, IBC, salud, pensión ni `net_pay`. `final_pay` puede ser negativo. Un empleado hourly sin jornadas pero con cargos en el periodo debe mostrar el reporte y los movimientos, no el estado vacío.

**Alternativa descartada:** proyectar cada cargo a `EmployeeAdjustment`. Duplicaría información y produciría una fila por movimiento en la tabla principal.

### Presentación compacta y exports

En el resumen se muestra una fila `Compras y préstamos (N)` con monto total y una línea secundaria `Productos: N · $X | Préstamos: N · $Y`. El detalle completo vive en una sección plegable "Movimientos del periodo" junto a los ajustes manuales, con fecha, categoría, descripción, monto, estado y acción de anular.

PDF muestra la fila agregada y un detalle posterior. Excel muestra la fila agregada en resumen y una hoja dedicada de movimientos. Los cargos no se incluyen en el reporte de empresa.

### Validación visual en entorno local

Antes de cerrar el cambio se debe verificar interactivamente `https://fonda.mango-app.test/`. Se crea o reutiliza una trabajadora marcada inequívocamente como test en la base local y se obtiene su cédula. `fonda.webplena.com` es producción y no se usa bajo ninguna circunstancia para esta validación.

La revisión debe completar producto y préstamo, observar portrait/landscape o viewport móvil/tablet, intentar monto vacío, cero, excesivo y doble toque, revisar confirmación, éxito, reset y retorno al documento, y comprobar en el reporte el agregado y detalle. Los cargos de prueba se anulan y el estado final se documenta. Si no existe acceso seguro o herramienta de navegador, esta verificación queda bloqueada y no se declara completa mediante inspección estática.

## Risks / Trade-offs

- **Impersonación por cédula:** otra persona puede registrar un cargo → Riesgo aceptado; mitigar con expiración, una operación por lookup, límites, throttle, confirmación y auditoría. Recomendar PIN en una fase posterior.
- **Doble toque/reintento:** puede duplicar dinero → UUID único, submit bloqueado y respuesta idempotente.
- **Total negativo:** cargos pueden superar la nómina → Mostrar claramente el valor negativo; no bloquear ni trasladar por decisión de negocio.
- **Reporte histórico mutable:** una anulación posterior cambia reportes regenerados → Consistente con reportes actuales sin snapshot; preservar registro y auditoría.
- **Vista de reporte saturada:** múltiples cargos producen ruido → Agregar en resumen y mover detalle a sección plegable/hoja separada.
- **Sesión compartida:** identidad puede quedar abierta → Expiración server-side, reset por inactividad y limpieza después del submit.
- **Validación local:** puede dejar datos que alteren verificaciones posteriores → Usar exclusivamente identidad/cargos locales de prueba y anular los movimientos al terminar. No ejecutar el flujo en producción.

## Migration Plan

1. Crear migración, enums, modelo, relaciones y factory; actualizar `ai-specs/specs/data-model.md` y `domain-model.md`.
2. Implementar Actions, Form Requests, limiter, controller y rutas de quiosco/admin.
3. Regenerar Wayfinder.
4. Implementar flujo Vue e i18n respetando el lenguaje visual del quiosco.
5. Integrar agregación, cálculo, vista, PDF y Excel.
6. Añadir cobertura de dominio, HTTP, roles, cross-company, idempotencia, reportes y exports.
7. Validar en `https://fonda.mango-app.test/` con trabajadora de prueba local y limpieza documentada; no acceder al quiosco de producción.

Rollback: revertir código y migración solo si no existen cargos reales. Una vez haya datos, desplegar primero una versión que ignore la tabla en reportes y conservar los registros para auditoría antes de retirar cualquier estructura.

## Open Questions

No quedan preguntas abiertas: el máximo inicial es 2.000.000 COP y la validación se realiza exclusivamente en el entorno local.
