## 1. Confirmaciones previas

- [x] 1.1 Añadir el máximo confirmado de 2.000.000 COP como default de `PAYROLL_KIOSK_CHARGE_MAX_AMOUNT` en configuración y verificar su carga con una prueba.
- [x] 1.2 Confirmar que la validación visual se ejecutará exclusivamente en `https://fonda.mango-app.test/` y que `fonda.webplena.com` es producción y queda fuera de las pruebas.

## 2. Persistencia de cargos

- [x] 2.1 Crear enums y migración de `employee_payroll_charges` con UUIDs únicos, claves foráneas, precisión monetaria, campos de anulación e índices tenant/periodo; ejecutar migración y prueba de esquema.
- [x] 2.2 Crear `EmployeePayrollCharge` en el dominio Employee con casts, fillable, scopes y relaciones tipadas a Company, Employee y usuario anulador; añadir relaciones inversas y ejecutar pruebas del modelo.
- [x] 2.3 Crear factory con estados `ProductPurchase`, `Loan`, `Active` y `Voided`, y verificar sus invariantes con PHPUnit.
- [x] 2.4 Actualizar `ai-specs/specs/data-model.md` y `ai-specs/specs/domain-model.md` con tabla, enums, relaciones y responsabilidad del dominio.

## 3. Captura backend desde quiosco

- [x] 3.1 Extender el lookup para emitir identidad/intención de cargo de 60 segundos y limpiar cualquier intent anterior, con pruebas de sesión, expiración y tenant.
- [x] 3.2 Implementar la Action idempotente de registro que deriva empresa, empleado, fecha, origen y estado en servidor y resuelve reintento equivalente o conflicto de payload.
- [x] 3.3 Crear Form Request para categoría, monto COP entero dentro del máximo, detalle opcional y UUID de intención, con reglas y mensajes traducibles.
- [x] 3.4 Crear controller delgado para registrar el cargo, consumir/limpiar la identidad en éxito y entregar respuestas diferenciadas para éxito, validación, conflicto y fallo.
- [x] 3.5 Registrar ruta pública tenant-scoped y limiter financiero por tenant/identidad/IP; probar request manipulado, empleado inactivo, cross-company, rate limit y una sola operación por lookup.
- [x] 3.6 Generar Wayfinder, ejecutar `npm run build`, correr las pruebas feature del endpoint y formatear PHP con `vendor/bin/pint --dirty --format agent`.

## 4. Gestión administrativa

- [x] 4.1 Implementar Action de anulación inmutable e idempotente que registra actor, instante y motivo y no altera los datos originales.
- [x] 4.2 Crear Form Request de anulación con motivo obligatorio y mensajes, aplicando autorización para admin de la empresa y super-admin.
- [x] 4.3 Crear controller y ruta administrativa tenant-scoped sin endpoints de edición ni hard delete.
- [x] 4.4 Regenerar Wayfinder, ejecutar build y cubrir con PHPUnit admin, super-admin, employee, guest, cross-company y segunda anulación; ejecutar Pint.

## 5. Cálculo y reporte

- [x] 5.1 Extender `GenerateEmployeeReport` para consultar cargos por empresa/empleado/periodo/estado, agregar conteos y subtotales por categoría y exponer detalle activo/anulado ordenado.
- [x] 5.2 Extender `CalculateReportCosts` con `payrollChargeTotal` post-neto y devolver sus totales sin cambiar devengado, IBC, salud, pensión o neto; cubrir cero, mezcla con otros ajustes y `final_pay` negativo.
- [x] 5.3 Tratar cargos como datos de reporte para empleados hourly sin jornadas y probar que no se muestra el estado vacío.
- [x] 5.4 Incluir fila agregada y detalle en PDF, y fila agregada más hoja dedicada en Excel; probar igualdad de montos con pantalla y exclusión financiera de cargos Voided.
- [x] 5.5 Ejecutar las pruebas focalizadas de reporte y exports y formatear todos los PHP modificados con Pint.

## 6. Interfaces Vue

- [x] 6.1 Revisar componentes UI reutilizables y patrones actuales del quiosco antes de añadir el flujo `categoría → monto → revisión → confirmación` con Wayfinder y props tipadas.
- [x] 6.2 Implementar tiles grandes, teclado/campo numérico COP, detalle opcional, resumen de quincena, submit bloqueado, éxito/error inequívocos y reset por expiración/inactividad.
- [x] 6.3 Aplicar Tailwind responsive y accesible para móvil/tablet, estados de foco, `role=status/alert`, controles mínimos de 48px y `prefers-reduced-motion`, conservando el lenguaje visual actual.
- [x] 6.4 Añadir en el reporte individual una sola fila agregada, desglose compacto y sección plegable de movimientos con estado y confirmación administrativa de anulación.
- [x] 6.5 Añadir traducciones completas en español e inglés y verificar que no queden strings de interfaz hardcodeados.
- [x] 6.6 Ejecutar formatter/linter frontend y `npm run build`, corrigiendo errores de Vue, TypeScript, Wayfinder y Tailwind.

## 7. Cobertura integral

- [x] 7.1 Revisar sistemáticamente cobertura para happy paths, validaciones, expiración, concurrencia/idempotencia, roles, cross-company, empleados inactivos, cargos anulados, límites de periodo, reporte negativo y exports; añadir casos faltantes.
- [x] 7.2 Ejecutar las suites focalizadas con `php artisan test --compact`, `npm run build` y `vendor/bin/pint --dirty --format agent` hasta que todo pase.

## 8. Verificación local

- [x] 8.1 Consultar la base de datos local para localizar o crear una trabajadora de prueba identificable en la empresa `fonda` y obtener su cédula.
- [x] 8.2 Abrir `https://fonda.mango-app.test/`, ingresar la cédula local de prueba y recorrer compra y préstamo completos en viewport móvil y tablet, verificando jerarquía visual, legibilidad, navegación atrás, monto vacío/cero/excesivo y confirmación que repite el monto; no acceder a producción.
- [x] 8.3 Simular doble toque/reintento y expiración, verificando una sola fila persistida, mensajes inequívocos, limpieza de sesión y retorno al ingreso de documento.
- [x] 8.4 Abrir el reporte individual de la trabajadora de prueba y verificar agregado, subtotales, detalle, `final_pay`, PDF y Excel contra los movimientos creados.
- [x] 8.5 Anular todos los cargos locales de validación con motivo de prueba, confirmar que dejan de afectar el total pero conservan auditoría y reportar el estado final.

## 9. Refinamiento de captura monetaria

- [x] 9.1 Ocultar el texto del máximo permitido sin retirar la validación y convertir el monto en un campo claramente rotulado que aplique separación de miles mientras se escribe.
- [x] 9.2 Mostrar los montos como "pesos" en revisión, confirmación y éxito, reforzar el detalle opcional y conservar la confirmación hasta el reset para eliminar el estado visual vacío.
- [x] 9.3 Añadir cobertura del estado de confirmación persistente y validar el flujo actualizado en móvil/tablet, PHPUnit, build, lint y formatter.
