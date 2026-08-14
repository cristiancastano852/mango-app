## 1. Cálculo de dominio

- [x] 1.1 Extender `CalculateReportCosts` para recibir el auxilio diario, calcular y exponer los componentes salarial, de auxilio y combinado sin alterar devengado, IBC ni seguridad social; ejecutar sus tests unitarios relacionados.
- [x] 1.2 Calcular en `GenerateEmployeeReport` el auxilio diario elegible con el divisor comercial configurado y pasarlo al calculador; agregar cobertura para empleados mensuales con/sin auxilio, `hourly` y rangos de reporte.

## 2. Presentación y exports

- [x] 2.1 Actualizar tipos, preview, fila de costos e i18n en `Reports/Employee.vue` para mostrar el valor combinado y el desglose salario + auxilio; verificar el build frontend.
- [x] 2.2 Actualizar Excel y PDF para mostrar el mismo descuento combinado y desglose, y ampliar los tests de exportación relacionados.

## 3. Verificación

- [x] 3.1 Ejecutar `vendor/bin/pint --dirty --format agent`, las pruebas PHPUnit afectadas y confirmar que el cálculo de referencia produce aproximadamente `$66.666,17` por día.
- [x] 3.2 Ejecutar `npm run build` y `npm run types:check`, registrando cualquier error preexistente no relacionado con el cambio.
- [x] 3.3 Revisar que no existan cambios de esquema, rutas, autorización ni persistencia y validar la implementación contra los artefactos OpenSpec.
