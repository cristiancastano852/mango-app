## ADDED Requirements

### Requirement: Acceso al registro de compra o préstamo después de identificar a la trabajadora

El quiosco SHALL ofrecer la acción "Registrar compra o préstamo" únicamente después de identificar por documento a una trabajadora activa de la empresa resuelta por el subdominio. La acción SHALL estar separada visualmente de entrada, salida y pausas y SHALL permanecer disponible independientemente del estado de asistencia.

**Business Rules:**
- La identidad SHALL expirar como máximo 60 segundos después del lookup.
- El quiosco SHALL volver a la pantalla de documento por expiración, cancelación, éxito o inactividad.
- El quiosco NO SHALL mostrar historial financiero, saldos ni cargos anteriores en el dispositivo compartido.

**Authorization:**
- Un visitante guest SHALL acceder al flujo solo con una identidad válida en la sesión de quiosco del tenant actual.
- Un empleado autenticado no obtiene permisos adicionales por su rol; el flujo público usa exclusivamente la identidad de quiosco.

#### Scenario: Trabajadora identificada ve la nueva acción
- **WHEN** el lookup encuentra una trabajadora activa de la empresa del subdominio
- **THEN** el quiosco muestra "Registrar compra o préstamo" bajo un grupo separado de las acciones de asistencia

#### Scenario: Estado de asistencia no bloquea el cargo
- **WHEN** la trabajadora identificada está fuera de turno, trabajando o en pausa
- **THEN** puede iniciar el flujo de compra o préstamo

#### Scenario: Identidad expirada no puede registrar
- **WHEN** han pasado más de 60 segundos desde el lookup sin confirmar una operación
- **THEN** el servidor rechaza la creación y el quiosco vuelve a solicitar el documento

### Requirement: Captura guiada y confirmación explícita

El flujo SHALL solicitar categoría, monto COP entero y detalle opcional, y SHALL presentar una revisión antes de registrar el cargo. Las categorías permitidas SHALL ser `ProductPurchase` y `Loan`.

**Business Rules:**
- El monto SHALL ser entero, mayor que cero y menor o igual al límite configurado para cargos de quiosco.
- El límite SHALL aplicarse sin mostrar su valor máximo en la interfaz del quiosco.
- El campo SHALL identificarse claramente como monto en pesos y SHALL aplicar separación de miles mientras la trabajadora escribe.
- El detalle SHALL ser opcional, texto plano y tener máximo 255 caracteres.
- La revisión SHALL mostrar trabajadora, categoría, monto formateado con la palabra "pesos", detalle cuando exista y periodo/quincena donde aplicará.
- El botón final SHALL repetir el monto con la palabra "pesos" y quedar deshabilitado mientras la petición está en curso.
- Ninguna navegación previa a la confirmación SHALL persistir un cargo.

#### Scenario: Registra compra de producto con detalle
- **WHEN** la trabajadora elige compra de producto, ingresa `25000`, escribe "Almuerzo y bebidas" y confirma "Registrar $25.000"
- **THEN** el sistema crea un único cargo `ProductPurchase` por 25000 con ese detalle

#### Scenario: Registra préstamo sin detalle
- **WHEN** la trabajadora elige préstamo, ingresa `100000`, deja vacío el detalle y confirma
- **THEN** el sistema crea un cargo `Loan` por 100000 con descripción nula

#### Scenario: Monto inválido no llega a confirmación
- **WHEN** se ingresa monto vacío, cero, negativo, fraccionario o superior al límite configurado
- **THEN** el formulario muestra un error accesible y no permite confirmar

#### Scenario: Cancelar revisión no persiste
- **WHEN** la trabajadora vuelve atrás o cancela desde la revisión
- **THEN** no se crea ningún cargo y puede corregir o abandonar el flujo

### Requirement: Autoridad del servidor y aislamiento por empresa

El endpoint SHALL derivar `company_id`, `employee_id`, `business_date`, `occurred_at`, `source` y estado desde `TenantContext`, sesión y reloj del servidor. El request público NO SHALL aceptar identificadores de empresa o empleado, fecha, estado ni campos de auditoría.

**Authorization:**
- La trabajadora de sesión SHALL pertenecer a la misma empresa del tenant actual y continuar activa al confirmar.
- Un identificador o intent de otro tenant SHALL ser rechazado sin crear cargo.
- La aplicación SHALL asignar explícitamente `company_id`; no dependerá de un usuario autenticado inexistente en el quiosco guest.

#### Scenario: Request intenta sustituir empleado
- **WHEN** un cliente manipulado incluye el ID de otra trabajadora en el body
- **THEN** el servidor ignora/rechaza ese campo y solo puede operar sobre la identidad válida de sesión

#### Scenario: Intent cross-company es rechazado
- **WHEN** un intent emitido para una empresa se presenta desde el subdominio de otra empresa
- **THEN** el servidor rechaza la operación y no persiste ningún cargo

#### Scenario: Trabajadora desactivada después del lookup
- **WHEN** la trabajadora queda inactiva antes de confirmar
- **THEN** la creación es rechazada y la identidad de quiosco se limpia

### Requirement: Registro idempotente y protegido contra repetición

Cada lookup SHALL emitir un `submission_uuid` aleatorio, asociado en sesión a empresa y trabajadora. El sistema SHALL consumirlo después de una creación exitosa y SHALL garantizar unicidad en base de datos.

**Business Rules:**
- Un reintento con el mismo UUID y payload SHALL devolver el mismo resultado exitoso sin crear otra fila.
- Reutilizar el mismo UUID con un payload distinto SHALL devolver conflicto.
- Un lookup posterior SHALL invalidar el intent anterior dentro de la misma sesión.
- La ruta de creación SHALL tener un rate limiter financiero separado del limiter de asistencia.

#### Scenario: Doble toque crea un solo cargo
- **WHEN** dos requests equivalentes llegan con el mismo `submission_uuid`
- **THEN** existe exactamente un cargo y ambos requests reciben una respuesta consistente

#### Scenario: UUID reutilizado con otro monto
- **WHEN** después de registrar 25000 se reenvía el mismo UUID con monto 50000
- **THEN** el servidor devuelve conflicto y conserva únicamente el cargo original de 25000

#### Scenario: Exceso de intentos es limitado
- **WHEN** una combinación de tenant, identidad e IP supera el límite financiero configurado
- **THEN** la ruta responde con rate limit y no crea cargos adicionales

### Requirement: Resultado inequívoco y limpieza del dispositivo compartido

Después de confirmar, el quiosco SHALL distinguir inequívocamente éxito de error. El éxito SHALL mostrar inmediatamente un mensaje explícito, categoría y monto registrado en pesos, permanecer visible durante el conteo de retorno, consumir la identidad y volver automáticamente al documento sin un estado visual vacío intermedio. El error SHALL indicar que no se registró ningún descuento y SHALL permitir una recuperación segura según el tipo de fallo.

#### Scenario: Éxito limpia la sesión
- **WHEN** el cargo se registra correctamente
- **THEN** se muestra confirmación de éxito con el monto
- **AND** se eliminan identidad e intent antes de volver al ingreso de documento

#### Scenario: Error no se presenta como éxito
- **WHEN** la base de datos rechaza la creación y no existe cargo persistido
- **THEN** el quiosco muestra "No se registró ningún descuento" y no muestra la confirmación verde

### Requirement: Validación del diseño en el quiosco local

La implementación SHALL ser verificada interactivamente en `https://fonda.mango-app.test/` con una trabajadora de prueba creada o identificada en la base local. La validación SHALL cubrir producto y préstamo, errores de monto, confirmación, doble toque, éxito, reset e interacción en viewport móvil y tablet. `fonda.webplena.com` es producción y NO SHALL utilizarse para esta verificación.

**Business Rules:**
- NO SHALL usarse producción para simular una deuda.
- Los movimientos locales de validación SHALL anularse, conservando auditoría.
- La inspección estática del código NO SHALL sustituir la validación interactiva solicitada.

#### Scenario: Validación segura de extremo a extremo
- **WHEN** la aplicación está disponible en `https://fonda.mango-app.test/` y existe una trabajadora local inequívocamente marcada como prueba
- **THEN** se ingresa su cédula y se completan los flujos de producto y préstamo en móvil/tablet
- **AND** se documentan resultado visual, registro en reporte, reset final y anulación/limpieza de los cargos de prueba

#### Scenario: Producción queda fuera de la validación
- **WHEN** se ejecuta la verificación interactiva del cambio
- **THEN** todas las peticiones y datos pertenecen al entorno local
- **AND** no se accede a `fonda.webplena.com`
