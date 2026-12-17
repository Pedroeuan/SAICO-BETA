# SAICO-BETA Móvil — Rediseño visual

## Resultado

Rediseño aplicado al proyecto Flutter existente, sin cambiar endpoints, repositorios,
reglas del backend, permisos, valores enviados, validaciones ni modelos académicos.
APK debug generada con `USE_MOCK_DATA=false` y dirección Tailscale conservada.
**90 pruebas Flutter aprobadas; Flutter Analyze sin incidencias.**

## A. Diagnóstico

Se revisaron AppButton, AppCard, AppSelect, tema institucional, scaffold adaptable,
tarjetas de vehículo, Inicio, formularios, historial, combustible, predicciones,
analítica y detalle de checklists. Se conservaron los cambios locales de fases
anteriores: no se restauraron ni descartaron archivos ajenos a esta tarea.

Problemas principales:
- Inicio usaba botones azules de ancho completo para accesos secundarios.
- Los selectores conservaban el menú clásico y la búsqueda era un acceso aparte.
- El detalle repetía una cabecera institucional de 210 px y después etiquetas planas.
- Combustible presentaba importes, lecturas y observaciones sin jerarquía suficiente.
- Los componentes ya eran compartidos, pero faltaban bloques de lectura y galería.

No se modificaron servicios ni lógica antes de esta revisión. Se eligió conservar
los colores institucionales, tipografías existentes y navegación, evitando una
reconstrucción o un nuevo sistema visual ajeno a SAICO.

## B. Inicio y botones

**Antes:** Combustible y Predicciones como grandes botones azules dentro de tarjetas.

**Ahora:** accesos `ActionTile` con fondo blanco, icono azul sobre fondo suave,
título, una línea de contexto y flecha. Toda la tarjeta es táctil. Navegan a las
mismas rutas y se muestran a los mismos roles.

Nueva solicitud conserva su callback y condición de salida activa, pero usa un
botón proporcionado y alineado al inicio. `AppButton` mantiene tipos, carga y
deshabilitación; cambia solo padding, altura mínima de 48 y esquinas de 14.
No se eliminaron confirmaciones ni bloqueos durante el envío.

## C. Todos los selectores

`AppSelect<T>` ahora abre un **panel inferior**, no la lista clásica:
- Campo limpio, etiqueta flotante, selección destacada, ellipsis y tooltip completo.
- Zona táctil con padding cómodo y borde redondeado, estados de error y deshabilitado.
- Marca de obligatoriedad conservada cuando existe un validador.
- Panel con título, cantidad de opciones, cierre y filas separadas.
- Nombre principal y detalle secundario cuando el texto original contiene ` - `
  (placa/marca/modelo o nombre/rol). Se conserva todo el texto y el mismo valor.
- Selección actual con fondo suave y check; alternativas con indicador de selección.
- Búsqueda para vehículos, choferes y solicitantes, aunque haya pocas opciones;
  también para cualquier catálogo con seis o más elementos.
- Opciones cortas de checklists se seleccionan en el mismo panel, sin buscador innecesario.
- Contenido del panel desplazable, SafeArea y espacio para teclado; no se agregaron
  dependencias ni animaciones propias.

Se conserva la API pública del componente para los ocho puntos de uso: solicitud
(tres campos), helper de checklists de salida/entrada, combustible (dos), analítica
y cálculo académico. La pantalla principal de predicciones sigue sin entrada manual.

El estado FormField sincroniza la selección externa y conserva la validación.
Cancelar no llama al callback. Elegir la opción nullable de analítica sigue enviando
null; no se confunde cancelar con seleccionar «Todos». Los elementos deshabilitados
siguen deshabilitados. No se cambiaron catálogos ni IDs del backend.

La búsqueda final en `lib/` no encontró DropdownButtonFormField, DropdownButton ni
DropdownMenu clásicos; DropdownMenuItem se mantiene como contenedor compatible de
las opciones existentes.

## D. Detalles y evidencias

Entrada y salida reutilizan el mismo proveedor y los mismos datos. Se reemplazó
la cabecera grande por secciones de lectura:

1. **Registro:** folio, estado, vehículo, fecha de salida y motivo cuando está disponible.
2. **Responsables:** chofer y solicitante.
3. **Lecturas registradas:** kilometraje y nivel de gasolina, con sus unidades.
4. **Fluidos:** limpiaparabrisas, aceite, anticongelante y frenos.
5. **Llantas y limpieza:** estado, cuatro calibraciones e interior/exterior.
6. **Observaciones:** contenido completo seleccionable, sin truncar el registro.
7. **Herramientas y documentos:** cuando corresponden a salida, conservando los
   indicadores Sí/No originales y su interpretación existente.
8. **Evidencias:** contador y miniaturas adaptables al ancho.

`DetailField` diferencia etiquetas secundarias de valores; `DetailGrid` permite dos
columnas cuando hay ancho y texto apropiados, o una con letra ampliada. Los valores
pueden copiarse. No se inventó una fecha de entrada que el modelo Flutter no expone.

`EvidenceGallery` permite tocar una foto para abrir un visor a pantalla completa,
ampliar con InteractiveViewer y recorrer las imágenes mediante gesto o botones.
Incluye cierre, contador, carga y placeholder de archivo no disponible. Si no hay
evidencias lo informa; no se crean imágenes de sustitución ni se cambian URLs.

No existía una pantalla independiente de solicitud: se mejoraron sus paneles
existentes y los datos de solicitud que ya llegan al detalle de checklist. No se
crearon nuevas rutas o consultas para aparentar una vista de detalle nueva.

## E. Tarjetas y secciones

- `AppCard`: radio uniforme de 20, borde fino y elevación suave de 0.5, sin tinte
  adicional que altere el blanco institucional.
- Combustible: cabecera de carga y fecha, importe destacado, chips de litros/tipo/
  tanque, lecturas agrupadas y bloques de proveedor/observaciones. Conserva los
  decimales, el dato ausente, la paginación y la copia del comprobante original.
- Historial: mismas rutas, folio, chofer y estado, con texto secundario más discreto
  y el estilo compartido de tarjetas/botones.
- Predicciones: icono de unidad, estado en un indicador suave y bloque separado
  para kilómetros/gasto. No cambia disponibilidad ni inventa cifras: permanece
  «Datos insuficientes» donde el backend lo indica.
- Formularios: reciben las tarjetas, botones y selectores compartidos sin cambiar
  reglas ni mensajes de validación necesarios.

## F. Textos

Cambios de presentación puntuales: «Copiar comprobante», «Unidad seleccionada»,
«Documentación», «Licencia del chofer», «Solicitante», «Registro», «Responsables» y
«Sin evidencias registradas». Los accesos muestran «Cargas e historial» y «Consulta
académica». Se conservaron advertencias sintéticas, recomendaciones de conexión,
errores de validación y datos completos que no conviene abreviar.

## G. Responsive

Se reutilizan AdaptivePageScaffold, SafeArea, listas desplazables y el grid de
formularios. Las nuevas secciones evitan anchos rígidos; filas con iconos usan
Expanded/Flexible. El detalle es desplazable y los campos cambian a una columna
cuando aumenta la letra. Miniaturas mantienen proporción y columnas según el ancho.
El panel del selector usa slivers para que también pueda desplazarse su cabecera
cuando queda poco espacio con teclado horizontal.

## H–I. Pruebas ejecutadas

| Comprobación | Resultado final |
|---|---|
| Flutter Analyze --no-pub | Sin incidencias |
| Suite Flutter completa | **90 pruebas aprobadas** |
| Compilación debug existente | Correcta |
| Preflight Tailscale y API | IP esperada, SELECT 1 local y 401 JSON correctos |
| Firma APK | Válida v1/v2, certificado debug existente |
| Paquete y permiso INTERNET | Conservados |
| URL Tailscale y textos nuevos dentro de APK | Verificados |
| Huellas de seis tablas operativas | Sin cambios frente al diagnóstico de fase 5.1 |

Cobertura agregada en esta fase: seis casos de detalle entrada/salida en 320×640,
800×393 y 900×1200 con escala 1.8; galería vacía; apertura/navegación/cierre del visor
y presencia del soporte de zoom; navegación de accesos administrativos; selección,
búsqueda y cancelación con ID original; tarjetas de combustible en vertical y
horizontal; selector con teclado simulado horizontal y letra ampliada.

También pasaron las pruebas existentes de login/sesión, solicitudes y sus envíos,
checklists, filtros analíticos, paginación, combustible y predicciones. La inferencia
académica de las pruebas sigue usando el modelo real de fase 4, no una predicción
numérica fija. Las pruebas de widgets simulan el transporte cuando corresponde;
no equivalen a una sesión real en Android.

Las pruebas existentes de selectores se adaptaron al nuevo componente, conservando
las comprobaciones de validación, IDs, filtros y envíos. Una prueba de paginación
apuntaba al último Scrollable, que ahora podía ser el de un SelectableText; se
cambió a la lista del historial y se repitió toda la suite. Las pruebas iniciales
fallidas no se consideran aprobadas hasta esa repetición final.

No se modificó código Laravel/Python, no se ejecutaron migraciones ni se
reentrenaron modelos. No se reejecutaron sus suites completas en esta tarea visual.
La verificación MySQL fue de solo lectura y confirmó iguales las huellas de
vehículos, salidas, checklists, condiciones, tiempos operativos y combustible.

### Comandos finales

Desde `mobile_apps/saico_vehiculos_mobile/`:

```powershell
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" analyze --no-pub
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" test --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8000/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
.\tailscale_mobile.ps1 -Action Build
```

Desde la raíz Laravel:

```powershell
php scripts/academic/phase5_1/inspect_history.php --verify=storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json
```

## Widgets y archivos

Nuevos:
- `lib/core/widgets/detail_widgets.dart`: SectionCard, DetailField, DetailGrid y ActionTile.
- `lib/core/widgets/evidence_gallery.dart`: miniaturas y visor de evidencias.
- `test/ui_redesign_test.dart`.
- `FASE_UI_REDESIGN.md` en la raíz del proyecto.

Modificados, relativos a `mobile_apps/saico_vehiculos_mobile/`:
- `lib/core/widgets/app_select.dart`, `app_card.dart`, `app_button.dart`.
- `lib/features/vehicle_requests/presentation/vehicle_operations_home_screen.dart`.
- `lib/features/vehicle_requests/presentation/request_vehicle_screen.dart`.
- `lib/features/checklists/presentation/checklist_detail_screen.dart`.
- `lib/features/fuel/presentation/fuel_screen.dart`.
- `lib/features/academic_fuel/presentation/predictions_screen.dart`.
- `test/app_select_test.dart`, `academic_fuel_test.dart`, `analytics_test.dart`,
  `predictions_test.dart`, `request_validation_test.dart`, `fuel_test.dart`.

Reutilizados: AppTheme/AppColors institucionales, AdaptivePageScaffold, StatusBadge,
VehicleCard, proveedores y navegación existentes. Sin dependencias visuales nuevas.

## APK generada

`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-debug.apk`

SHA-256: `D4977579483C5AD40B79BFC09A6F3E5E6988FFDF1CFD0519C9537CC3C3E746F8`.

- Debug, `USE_MOCK_DATA=false`, compilación incremental con el script existente.
- URL verificada: `http://100.124.207.117:8000/api/mobile/v1`.
- Paquete conservado: `com.saico.saico_vehiculos_mobile`, versión 1.0.0 (1).
- Certificado debug SHA-256:
  `3976ac1b8cd746517829e2e734691b446c145e343993b76503fb59f64bd17013`.
- INTERNET conservado; no se cambió Tailscale, firewall, .env o configuración Android.

## Limitaciones pendientes

ADB no detectó dispositivos: no se instaló esta APK ni se hizo validación visual en
un teléfono físico durante esta ejecución. Este informe ofrece descripciones
antes/después, **no capturas Android que no se hayan tomado**.

Pendiente en Android: actualizar la APK; revisar Inicio y navegación; seleccionar
vehículo/chofer con teclado y nombres largos; abrir registros existentes y fotos;
comprobar zoom táctil real, letra ampliada y orientación; cancelar formularios sin
crear operaciones ficticias. Probar Wi-Fi/datos móviles manteniendo Tailscale.

Los archivos históricos ausentes siguen ausentes: el nuevo visor los informa,
no los restaura. El placeholder no sustituye evidencia. Las pruebas automatizadas
no garantizan ausencia de problemas en todas las combinaciones de Android,
teclado y accesibilidad.

Las predicciones siguen siendo académicas; este rediseño no habilita un pronóstico
semanal ni cambia la condición «Datos insuficientes» definida en la fase 5.1.
