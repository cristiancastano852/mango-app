## Why

Las trabajadoras registran actualmente por WhatsApp los productos consumidos y préstamos o adelantos recibidos, lo que obliga a consolidarlos manualmente al final de la quincena y aumenta el riesgo de omisiones y errores. El quiosco ya ofrece un punto de autoservicio por empresa e identificación por documento, por lo que puede capturar estos cargos de forma simple, trazable y aplicarlos automáticamente al reporte individual.

## What Changes

- Añadir al quiosco una acción independiente **"Registrar compra o préstamo"**, disponible después de identificar a la trabajadora y separada visualmente de entrada, salida y pausas.
- Implementar un flujo enfocado: elegir `Compra de producto` o `Préstamo/adelanto`, ingresar monto COP entero y detalle opcional, revisar explícitamente la operación y confirmar un botón que repite el monto.
- Persistir cada operación en una entidad dedicada de cargos de nómina, tenant-scoped, auditable, sin eliminación física y con idempotencia para impedir duplicados por doble toque o reintento.
- Aplicar automáticamente los cargos activos cuya fecha cae dentro del periodo del reporte individual, después del neto y sin modificar IBC, salud ni pensión.
- Mantener los préstamos del MVP como descuentos completos dentro de la quincena de registro, sin saldo ni cuotas automáticas.
- Permitir que solo `admin` o `super-admin` anulen un cargo, exigiendo motivo y conservando el registro original.
- Presentar en el resumen una sola línea agregada de compras y préstamos, con conteo y desglose compacto por categoría; el detalle completo se mostrará en una sección plegable para no saturar el reporte.
- Actualizar PDF y Excel con un resumen equivalente y detalle separado de movimientos.
- Aceptar que los cargos puedan dejar `final_pay` negativo, mostrando la advertencia existente o una equivalente sin bloquear la visualización o exportación.
- Añadir controles compensatorios porque el quiosco seguirá usando solo documento: identidad de corta duración, una operación por lookup, empleado/empresa derivados del servidor, revalidación de usuario activo, límite de monto, throttle dedicado, confirmación explícita y limpieza inmediata de sesión.
- Incluir una validación de diseño y usabilidad exclusivamente en `https://fonda.mango-app.test/`: usar o crear una trabajadora de prueba en la base local, ingresar su cédula y simular de extremo a extremo producto y préstamo, verificando claridad, prevención de errores, tablet/móvil, confirmación, éxito y reinicio. `fonda.webplena.com` es producción y NO SHALL usarse para esta validación.

## Capabilities

### New Capabilities
- `kiosk-payroll-charge-capture`: Captura segura e idempotente de compras y préstamos desde el flujo público del quiosco, con revisión y confirmación explícita.
- `employee-payroll-charge-management`: Modelo auditable y gestión administrativa de cargos, incluyendo listado por empleado/periodo y anulación con motivo.
- `payroll-charge-reporting`: Agregación de cargos activos por periodo y aplicación post-neto en reporte individual, PDF y Excel.

### Modified Capabilities
- `employee-payroll-adjustments`: La fórmula de `final_pay` incorpora los cargos automáticos del quiosco como deducción separada, conservando los ajustes manuales existentes.
- `report-cost-summary-display`: El resumen individual presenta compras y préstamos de forma agregada y desplaza el detalle a una sección secundaria para evitar saturación.

## Non-goals

- No añadir PIN, contraseña, aprobación administrativa previa ni autorización de supervisor en el MVP.
- No crear catálogo de productos, inventario, cantidades ni precios configurables; el monto es manual y el detalle opcional.
- No manejar saldo, cuotas, pagos parciales ni traslado automático de préstamos entre periodos.
- No limitar `final_pay` a cero ni trasladar automáticamente un excedente a la siguiente quincena.
- No mostrar historial financiero privado en el dispositivo compartido ni permitir que la trabajadora anule desde el quiosco.
- No modificar el reporte consolidado de empresa ni crear un cierre/snapshot inmutable de nómina.

## Impact

- **Dominios:** Employee para la entidad y gestión de cargos; TimeTracking para su agregación y aplicación en reportes; Shared para patrones tenant existentes.
- **Base de datos:** sí requiere migración, modelo, enum(s), factory e índices para `company_id`, empleado, periodo/estado y UUID de idempotencia.
- **Backend:** nuevas Actions y Form Requests para registro desde quiosco y anulación administrativa; rutas tenant públicas y rutas admin; extensión de `GenerateEmployeeReport` y `CalculateReportCosts`.
- **Frontend:** nuevo flujo dentro de `Kiosk/Index.vue` o componentes dedicados, gestión compacta en el reporte individual, i18n y estados de confirmación/error/reinicio.
- **Exports:** resumen agregado y detalle de cargos en PDF y Excel.
- **Multi-tenancy:** cada cargo lleva `company_id`; el quiosco deriva empresa y empleado exclusivamente de `TenantContext` y sesión; admin queda restringido a su compañía y super-admin mantiene acceso global.
- **Roles:** el quiosco guest puede crear cargos para la identidad de sesión; `admin` y `super-admin` pueden consultar/anular; `employee` autenticado no obtiene nuevas rutas administrativas.
- **Seguridad:** se acepta conscientemente la identificación por documento, con mitigaciones de expiración, idempotencia, límites, throttle y auditoría.
- **Verificación visual:** se ejecuta en `https://fonda.mango-app.test/` con una trabajadora de prueba local; producción queda explícitamente fuera de la prueba.
- **Dependencias:** no se prevén paquetes nuevos.
