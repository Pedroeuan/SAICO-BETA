# Fase 2 — Mejoras funcionales de SAICO-BETA móvil

Entorno exclusivo de desarrollo local. API conservada:
`http://100.124.207.117:8000/api/mobile/v1`.

## Implementación por etapas

### A. Historial

- Se interpretan `data` y `meta.current_page/last_page/total` del contrato actual.
- Botón **Cargar más**, indicador de carga y reintento sin perder la lista.
- Fusión por ID; las solicitudes simultáneas de la misma página se bloquean.
- Un error no incrementa la página. Se conserva el mensaje de historial vacío.
- Orden secundario por ID en Laravel para fechas de salida iguales.
- Actualizar inicia una lectura nueva desde la primera página. No hay snapshot
  histórico entre solicitudes: si otro usuario modifica el historial mientras se
  pagina, actualizar permite volver a conciliarlo; no se cambió a cursores.

### B. Salida activa

Se consulta `/salidas/activa` independientemente del historial. Un error de esa
consulta no se interpreta como ausencia de salida activa. Se conservan las
acciones de los checklists y se renueva su detalle después de guardarlos.

### C. Sesión

- Cerrar sesión visible en inicio; usa `POST /auth/logout` antes de limpiar token.
- Si logout falla por conexión, se conserva la sesión y se informa el error.
- Recuperación del token seguro al abrir la aplicación.
- Solo 401 confirmado invalida el token; timeout/500/desconexión no lo eliminan.
- Navegación central protegida y redirección al login por sesión inválida.
- Reintento de consulta de perfil y separación de los datos consultados por token.

### D. Errores

Mensajes sin trazas, SQL o excepciones de Dio. Reintentos explícitos de lectura en
inicio, solicitud, detalle y checklists. Se conservan los valores del formulario
si falla el envío. No se agregaron reintentos automáticos de POST.

### E. Kilometraje

Cliente: obligatorio, entero, no negativo; salida >= kilometraje actual; entrada
> kilometraje de salida. Backend: se mantienen las reglas de tipo/obligatoriedad
de los Requests; se agrega la guarda de salida en la transacción con lectura del
vehículo bloqueada. La entrada conserva su regla estrictamente creciente.
No se corrigieron odómetros históricos ni se modificó el formulario web.

### F. Validación visual

La solicitud reúne errores en **No se puede enviar la solicitud**, resalta campos,
conserva valores y muestra errores 422 de Laravel. Se bloquean envíos dobles.
Solo se muestra éxito después de que el POST haya terminado correctamente.
Los checklists validan también los campos de las pestañas no visibles y reúnen
errores de kilometraje, hora, observaciones, selecciones y tres fotografías.

## Verificaciones

- Flutter Analyze sin incidencias.
- Suite Flutter: 52 pruebas aprobadas, incluyendo las existentes y las nuevas.
- PHPUnit: 21 pruebas, 137 aserciones correctas, en los archivos MobileMileageValidationTest,
  MobileAnalyticsTest, OperationalTimeTest y OperationalDatasetTest.
- Las pruebas PHP que escriben usan SQLite en memoria; las nuevas guardas se
  comprueban sin escribir sobre MySQL. No se ejecutaron migraciones sobre la BD local.
- Lectura de los controladores reales, con un administrador existente y transacción
  MySQL READ ONLY terminada con rollback: páginas de 10 y 8 filas, 18 IDs únicos,
  sin duplicados; salida activa `null` en ese corte. No es una sesión HTTP Android.
- Tailscale y comprobación de API/MySQL mediante `tailscale_mobile.ps1 -Action Check` correctos.
- Los casos con salida activa, errores de red, 401, logout, reapertura y 422 se
  verificaron mediante pruebas aisladas; no se fabricaron datos para la APK real.
- Se detectaron y corrigieron un desbordamiento de la barra superior con texto
  ampliado y un spinner que seguía animándose detrás del diálogo de error.
- Se corrigió el contexto de una comprobación CLI de solo lectura y un adaptador
  de red del test de navegación; los reintentos finales pasaron.

## Archivos de esta fase

Rutas móviles relativas a `mobile_apps/saico_vehiculos_mobile/`.

Modificados:

- `lib/app/app.dart`
- `lib/app/router/app_router.dart`
- `lib/core/network/api_client.dart`
- `lib/core/network/dio_interceptor.dart`
- `lib/core/network/network_error_formatter.dart`
- `lib/features/analytics/data/analytics_repository.dart`
- `lib/features/auth/application/session_provider.dart`
- `lib/features/auth/data/auth_repository.dart`
- `lib/features/auth/presentation/login_screen.dart`
- `lib/features/checklists/presentation/arrival_checklist_screen.dart`
- `lib/features/checklists/presentation/checklist_detail_screen.dart`
- `lib/features/checklists/presentation/checklist_form_shell.dart`
- `lib/features/checklists/presentation/departure_checklist_screen.dart`
- `lib/features/vehicle_requests/application/vehicle_operations_controller.dart`
- `lib/features/vehicle_requests/data/vehicle_request_repository.dart`
- `lib/features/vehicle_requests/presentation/request_vehicle_screen.dart`
- `lib/features/vehicle_requests/presentation/vehicle_operations_home_screen.dart`
- `test/analytics_test.dart`
- `test/home_tabs_test.dart`
- `TAILSCALE.md` (nota de recuperación de sesión actualizada).

Nuevos:

- `lib/core/widgets/load_error_view.dart`
- `lib/core/widgets/validation_dialog.dart`
- `lib/features/checklists/data/mileage_validation.dart`
- `lib/features/vehicle_requests/domain/request_validation.dart`
- `test/checklist_validation_test.dart`
- `test/mileage_validation_test.dart`
- `test/network_errors_test.dart`
- `test/request_validation_test.dart`
- `test/session_recovery_test.dart`
- `test/session_router_test.dart`
- `test/vehicle_pagination_test.dart`
- `FASE_2.md`

Rutas de la raíz Laravel:

- Modificado: `app/Services/Mobile/MobileVehiculoService.php`.
- Nuevo: `app/Services/Mobile/MileageValidator.php`.
- Nuevo: `tests/Unit/MobileMileageValidationTest.php`.

La configuración de red, `app_config.dart`, el overlay Android debug y los scripts
de la fase 1 se conservaron. Los cambios de esa fase ya existían en el árbol de
trabajo. No se modificaron `.env`, endpoints, modelos, controladores, fotos ni
registros operativos. No se accedió a producción.

## Entrega y comprobaciones manuales

Compilar con el procedimiento existente:

```powershell
.\tailscale_mobile.ps1 -Action Build
```

Salida: `build/app/outputs/flutter-apk/app-debug.apk`, debug y `USE_MOCK_DATA=false`.
Compilación final verificada: URL Tailscale presente en el kernel, INTERNET y HTTP
debug habilitados, firma v1/v2 correcta. La herramienta de firma informa
advertencias de metadatos META-INF, sin fallo de verificación.

Ruta absoluta:
`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-debug.apk`

SHA-256:
`7FD83B6CA2068AC479C71E724F95BA86CBCACDB520149267938D37CF5720A713`.

ADB no detectó ningún dispositivo al finalizar: **no se instaló la APK ni se
ejecutaron pruebas físicas en Android en esta fase**.
La instalación depende de que Android esté disponible y autorizado por ADB;
si no, instalar manualmente como actualización sin borrar datos de la aplicación.

Con la misma APK y una cuenta local real:

1. Login, cierre/apertura y logout; comprobar que vuelve al login.
2. Historial: cargar las páginas, desplazarse y volver; no repetir IDs.
3. Consultar la pestaña de movimientos con y sin una salida activa autorizada.
4. Solicitud vacía: un solo diálogo con errores; completar campos y revisarlos.
5. Durante una lectura, desconectar/restaurar Tailscale y reintentar.
6. Cerrar y abrir sin servidor: conservar token; recuperar red y reintentar perfil.
7. Validar kilometrajes inválidos y fotografías sin guardar una operación real.
8. Repetir en Wi-Fi y datos móviles sin recompilar ni reinstalar.

Las operaciones reales de creación de salidas/checklists, la revocación de tokens
y la captura de fotografías se dejan al usuario sobre datos de desarrollo
autorizados. No se ejecutaron POST contra sus operaciones para probar.
La ausencia de fotografías históricas identificada en la fase 1 no se reparó ni
se sustituyó con imágenes ficticias.
